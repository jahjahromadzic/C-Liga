<?php

namespace App\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use Illuminate\Support\Facades\DB;

/**
 * The end of the tournament day: the best individuals, the charity money (C-Duga) and handing
 * the tournament over to the admin — docs/LEAGUE_RULES.md, section 15.
 *
 * - Possible once every match is finished, the final included.
 * - The top scorer is worked out from the goals. Only when players are still equal after
 *   čl. 11.13 a) (fewer matches) the delegate chooses one of them.
 * - Awards may stay empty; the delegate is told which ones before he submits.
 */
final class TournamentSubmission
{
    /** Award → column in tournaments and its name for the delegate. */
    private const array AWARDS = [
        'top_scorer' => ['top_scorer_id', 'najbolji strijelac'],
        'best_player' => ['best_player_id', 'najbolji igrač'],
        'best_goalkeeper' => ['best_goalkeeper_id', 'najbolji vratar'],
        'fair_play' => ['fair_play_team_id', 'fair play ekipa'],
    ];

    public function __construct(private readonly Tournament $tournament) {}

    /** @return list<string> */
    public static function awards(): array
    {
        return array_keys(self::AWARDS);
    }

    /** Why the tournament cannot be submitted yet; null when everything was played. */
    public function problem(): ?string
    {
        $final = $this->tournament->matches()->where('stage', MatchStage::Final)->first();

        if ($final === null || $final->status !== MatchStatus::Finished) {
            return 'Najbolji pojedinci i predaja turnira se otvaraju kad se završi finale.';
        }

        $unfinished = $this->tournament->matches()
            ->whereNotIn('status', [MatchStatus::Finished, MatchStatus::Cancelled])
            ->exists();

        return $unfinished ? 'Još nisu završene sve utakmice.' : null;
    }

    /**
     * Players with the most goals; of those, only the ones who needed the fewest matches.
     * Own goals and forfeits do not count (čl. 5.13).
     *
     * @return array{goals: int, playerIds: list<int>}
     */
    public function leadingScorers(): array
    {
        $goals = Goal::query()
            ->where('is_own_goal', false)
            ->whereNotNull('player_id')
            ->whereHas('match', fn ($query) => $query
                ->where('tournament_id', $this->tournament->id)
                ->where('status', MatchStatus::Finished)
                ->where('result_type', '!=', MatchResultType::Forfeit))
            ->selectRaw('player_id, count(*) as total')
            ->groupBy('player_id')
            ->pluck('total', 'player_id')
            ->map(fn ($total): int => (int) $total)
            ->all();

        if ($goals === []) {
            return ['goals' => 0, 'playerIds' => []];
        }

        $most = max($goals);
        $fewest = PHP_INT_MAX;
        $leaders = [];

        foreach (array_keys($goals, $most, true) as $playerId) {
            $matches = $this->matchesOf($playerId);

            if ($matches < $fewest) {
                $fewest = $matches;
                $leaders = [];
            }

            if ($matches === $fewest) {
                $leaders[] = $playerId;
            }
        }

        return ['goals' => $most, 'playerIds' => $leaders];
    }

    /** The only leading scorer, or the one the delegate chose among equals. */
    public function topScorerId(): ?int
    {
        $leaders = $this->leadingScorers()['playerIds'];

        if (count($leaders) === 1) {
            return $leaders[0];
        }

        $chosen = $this->tournament->top_scorer_id;

        return in_array($chosen, $leaders, true) ? $chosen : null;
    }

    /** Sets one award (a player, or a team for fair play); null clears it. */
    public function choose(string $award, ?int $id): void
    {
        $this->change(function (Tournament $tournament) use ($award, $id): void {
            if ($id !== null) {
                $allowed = match ($award) {
                    'top_scorer' => in_array($id, $this->leadingScorers()['playerIds'], true),
                    'fair_play' => $tournament->registrations()->where('team_id', $id)->exists(),
                    default => $tournament->rosterEntries()->where('player_id', $id)->exists(),
                };

                if (! $allowed) {
                    throw new SubmissionException($award === 'top_scorer'
                        ? 'Najbolji strijelac mora biti jedan od igrača s najviše golova.'
                        : 'Izaberi nekoga ko je igrao na ovom turniru.');
                }
            }

            $tournament->update([self::AWARDS[$award][0] => $id]);
        });
    }

    public function setCharity(?float $amount): void
    {
        $this->change(fn (Tournament $tournament) => $tournament->update(['charity_amount' => $amount]));
    }

    /** @return list<string> what is still empty, in words for the delegate */
    public function missing(): array
    {
        $missing = [];

        foreach (self::AWARDS as $award => [$column, $label]) {
            $value = $award === 'top_scorer' ? $this->topScorerId() : $this->tournament->getAttribute($column);

            if ($value === null) {
                $missing[] = $label;
            }
        }

        if ($this->tournament->charity_amount === null) {
            $missing[] = 'C-Duga';
        }

        return $missing;
    }

    /** Hands the tournament over to the admin. After this the delegate can only look at it. */
    public function submit(): void
    {
        $this->change(function (Tournament $tournament): void {
            $tournament->forceFill([
                'top_scorer_id' => $this->topScorerId(),
                'status' => TournamentStatus::Submitted,
                'submitted_at' => now(),
            ])->save();
        });
    }

    /** Finished matches (not byes) of every team at this tournament that had the player on its list. */
    private function matchesOf(int $playerId): int
    {
        $entries = TournamentTeam::withReentries(TournamentPlayer::query()
            ->where('tournament_id', $this->tournament->id)
            ->where('player_id', $playerId)
            ->pluck('tournament_team_id')
            ->all());

        return GameMatch::query()
            ->where('tournament_id', $this->tournament->id)
            ->where('status', MatchStatus::Finished)
            ->whereNotNull('away_entry_id')
            ->where(fn ($query) => $query->whereIn('home_entry_id', $entries)->orWhereIn('away_entry_id', $entries))
            ->count();
    }

    /** @param  callable(Tournament): mixed  $change */
    private function change(callable $change): void
    {
        DB::transaction(function () use ($change): void {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();

            if ($tournament->status !== TournamentStatus::InProgress) {
                throw new SubmissionException('Turnir je predan i više se ne može mijenjati.');
            }

            $problem = $this->problem();

            if ($problem !== null) {
                throw new SubmissionException($problem);
            }

            $change($tournament);
            $this->tournament->setRawAttributes($tournament->getAttributes(), true);
        });
    }
}
