<?php

namespace App\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Models\GameMatch;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Finale (završni turnir) — docs/LEAGUE_RULES.md, sections 2.4 and 7.
 *
 * - The best 6 teams of the league table that played at least 33 % of the tournaments.
 *   A team that withdraws is replaced: everyone below moves up and the 7th joins.
 * - No draw: the bracket follows the table. Round 1: 4–5 and 3–6 (1 and 2 wait).
 *   Semi-finals: 1 – winner 4–5, 2 – winner 3–6. Then the final. No match for 3rd place;
 *   the admin picks 3rd from the semi-final losers when approving (čl. 7.7).
 * - The Finale gives no league points (TournamentResult).
 */
final class FinalsDraw
{
    /** The bracket of čl. 2.7 is written for six teams. */
    private const int TEAMS = 6;

    public function __construct(private readonly Tournament $finals) {}

    /**
     * Teams that go to the Finale, best first. Teams that withdrew are skipped.
     *
     * @return Collection<int, LeagueTableRow>
     */
    public function qualified(): Collection
    {
        $season = $this->season();
        $this->ensureSeasonFinished($season);

        [$rows, $tie] = self::candidates($season);

        if ($tie !== []) {
            $names = implode(', ', array_map(fn (Team $team): string => $team->name, $tie));

            throw new DrawException("Ove ekipe su u tabeli potpuno izjednačene: {$names}. Admin prvo u sezoni upiše koja je bolja (čl. 5.6).");
        }

        return $rows->take((int) $season->rule('finals_team_count'))->values();
    }

    /**
     * Teams the league has to put in order before anybody can go to the Finale: equal on every rule
     * and fighting for a place, also for the place of a team that withdrew. Empty while the season
     * is still played.
     *
     * @return list<Team>
     */
    public static function undecided(Season $season): array
    {
        $regular = $season->tournaments()->reorder()->where('type', TournamentType::Regular)->get();

        if ($regular->isEmpty() || $regular->contains(fn (Tournament $tournament): bool => ! $tournament->isApproved())) {
            return [];
        }

        return self::candidates($season)[1];
    }

    /** @return array{Collection<int, LeagueTableRow>, list<Team>} qualified teams that did not withdraw, best first, and the undecided ones */
    private static function candidates(Season $season): array
    {
        $out = TournamentTeam::query()
            ->whereIn('tournament_id', $season->tournaments()->reorder()->where('type', TournamentType::Finals)->select('id'))
            ->whereIn('status', [RegistrationStatus::Withdrawn, RegistrationStatus::NoShow])
            ->pluck('team_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $table = new LeagueTable($season);
        $rows = $table->rows()
            ->filter(fn (LeagueTableRow $row): bool => $row->qualifiesForFinals && ! in_array($row->team->id, $out, true))
            ->values();

        return [$rows, $table->tie($rows, (int) $season->rule('finals_team_count'))];
    }

    /**
     * Registers the qualified teams with their seed (1 = best). Run it again after a team
     * withdraws: the next team joins and the seeds move up.
     *
     * @return Collection<int, TournamentTeam> by seed
     */
    public function register(): Collection
    {
        return DB::transaction(function (): Collection {
            $this->lock();

            if ($this->finals->matches()->exists()) {
                throw new DrawException('Kostur Finala je već napravljen, ekipe se više ne mijenjaju.');
            }

            $qualified = $this->qualified();
            $teamIds = $qualified->map(fn (LeagueTableRow $row): int => $row->team->id)->all();

            // Teams that dropped out of the top places (e.g. a result was corrected).
            $this->finals->registrations()
                ->where('status', RegistrationStatus::Registered)
                ->whereNotIn('team_id', $teamIds)
                ->delete();

            foreach ($qualified->values() as $index => $row) {
                TournamentTeam::query()->updateOrCreate(
                    ['tournament_id' => $this->finals->id, 'team_id' => $row->team->id, 'is_reentry' => false],
                    ['seed' => $index + 1, 'status' => RegistrationStatus::Registered],
                );
            }

            return $this->seeded();
        });
    }

    /** What drawNextRound() would make now, as in "Napravi parove polufinala"; throws when something has to happen first. */
    public function nextRound(): string
    {
        $knockout = $this->finals->matches()
            ->whereIn('stage', [MatchStage::Knockout, MatchStage::Final])
            ->get();

        if ($knockout->isEmpty()) {
            if ($this->seeded()->count() === self::TEAMS) {
                $this->ensureTeamsFollowTheTable();
            }

            return 'parove predkola';
        }

        $round = (int) $knockout->max('round');

        if ($knockout->contains(fn (GameMatch $match): bool => $match->stage === MatchStage::Final)) {
            throw new DrawException('Finale je već napravljeno.');
        }

        if ($knockout->contains(fn (GameMatch $match): bool => $match->status !== MatchStatus::Finished)) {
            throw new DrawException('Prvo unesi rezultate svih izvučenih utakmica.');
        }

        return $round === 1 ? 'parove polufinala' : 'finale';
    }

    /**
     * Makes the next round of the fixed bracket: round 1, then the semi-finals, then the final.
     *
     * @return Collection<int, GameMatch>
     */
    public function drawNextRound(): Collection
    {
        $knockout = $this->finals->matches()
            ->whereIn('stage', [MatchStage::Knockout, MatchStage::Final])
            ->get();

        if ($knockout->isEmpty()) {
            return $this->roundOne();
        }

        $round = (int) $knockout->max('round');
        $winner = fn (GameMatch $match): int => (int) $match->winner_entry_id;
        $current = $knockout->where('round', $round)->values();

        if ($current->contains(fn (GameMatch $match): bool => $match->status !== MatchStatus::Finished)) {
            throw new DrawException('Prvo unesi rezultate svih izvučenih utakmica.');
        }

        $draw = new KnockoutDraw($this->finals);

        if ($round === 1) {
            $seeds = $this->seeded()->keyBy('seed');
            $match45 = $this->matchOf($current, (int) $seeds->get(4)?->id);
            $match36 = $this->matchOf($current, (int) $seeds->get(3)?->id);

            return $draw->drawManual([
                [(int) $seeds->get(1)?->id, $winner($match45)],
                [(int) $seeds->get(2)?->id, $winner($match36)],
            ]);
        }

        if ($current->count() === 2) {
            return $draw->drawManual([[$winner($current[0]), $winner($current[1])]]);
        }

        throw new DrawException('Finale je već napravljeno.');
    }

    /** @return Collection<int, GameMatch> */
    private function roundOne(): Collection
    {
        return DB::transaction(function (): Collection {
            $tournament = $this->lock();

            if (! in_array($tournament->status, [TournamentStatus::Planned, TournamentStatus::InProgress], true)) {
                throw new DrawException('Kostur se pravi samo prije i tokom Finala.');
            }

            $seeds = $this->seeded()->keyBy('seed');

            if ($seeds->count() !== self::TEAMS || array_diff(range(1, self::TEAMS), $seeds->keys()->all()) !== []) {
                throw new DrawException('Za Finale treba potvrditi tačno šest ekipa (nosioci 1–6).');
            }

            $this->ensureTeamsFollowTheTable();

            $id = fn (int $seed): int => (int) $seeds->get($seed)?->id;

            /** @var Collection<int, GameMatch> $matches */
            $matches = new Collection;
            $matchNo = 0;

            foreach ([[4, 5], [3, 6]] as [$home, $away]) {
                $matches->push($this->match(++$matchNo, $id($home), $id($away)));
            }

            // 1 and 2 go straight to the semi-finals.
            foreach ([1, 2] as $seed) {
                $matches->push(GameMatch::create([
                    'tournament_id' => $this->finals->id,
                    'stage' => MatchStage::Knockout,
                    'round' => 1,
                    'match_no' => ++$matchNo,
                    'home_entry_id' => $id($seed),
                    'away_entry_id' => null,
                    'result_type' => MatchResultType::Bye,
                    'winner_entry_id' => $id($seed),
                    'status' => MatchStatus::Finished,
                ]));
            }

            if ($tournament->status === TournamentStatus::Planned) {
                $tournament->update(['status' => TournamentStatus::InProgress]);
            }

            $this->finals->setRawAttributes($tournament->getAttributes(), true);

            return $matches;
        });
    }

    private function match(int $matchNo, int $home, int $away): GameMatch
    {
        return GameMatch::create([
            'tournament_id' => $this->finals->id,
            'stage' => MatchStage::Knockout,
            'round' => 1,
            'match_no' => $matchNo,
            'home_entry_id' => $home,
            'away_entry_id' => $away,
            'result_type' => MatchResultType::Played,
            'status' => MatchStatus::Scheduled,
        ]);
    }

    /** @param  Collection<int, GameMatch>  $matches */
    private function matchOf(Collection $matches, int $entryId): GameMatch
    {
        $match = $matches->first(fn (GameMatch $m): bool => $m->home_entry_id === $entryId || $m->away_entry_id === $entryId);

        if (! $match instanceof GameMatch) {
            throw new DrawException('Kostur Finala nije ispravan.');
        }

        return $match;
    }

    /** @return Collection<int, TournamentTeam> registered teams by seed */
    public function seeded(): Collection
    {
        return $this->finals->registrations()
            ->with('team')
            ->where('status', RegistrationStatus::Registered)
            ->whereNotNull('seed')
            ->orderBy('seed')
            ->get();
    }

    /** After the teams were taken an approval may be taken back, or a tournament approved again. */
    private function ensureTeamsFollowTheTable(): void
    {
        $now = $this->qualified()->map(fn (LeagueTableRow $row): int => $row->team->id)->all();
        $taken = $this->seeded()->map(fn (TournamentTeam $entry): int => $entry->team_id)->values()->all();

        if ($now !== $taken) {
            throw new DrawException('Tabela lige se promijenila. Ponovo uzmi ekipe iz tabele.');
        }
    }

    private function season(): Season
    {
        if ($this->finals->type !== TournamentType::Finals || $this->finals->format !== TournamentFormat::Knockout) {
            throw new DrawException('Ovo nije Finale sezone.');
        }

        return $this->finals->season()->firstOrFail();
    }

    private function ensureSeasonFinished(Season $season): void
    {
        $open = $season->tournaments()
            ->where('type', TournamentType::Regular)
            ->where('status', '!=', TournamentStatus::Approved)
            ->exists();

        if ($open) {
            throw new DrawException('Prije Finala moraju biti odobreni svi turniri sezone.');
        }
    }

    private function lock(): Tournament
    {
        return Tournament::query()->whereKey($this->finals->id)->lockForUpdate()->firstOrFail();
    }
}
