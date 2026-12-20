<?php

namespace App\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Tournament;
use Illuminate\Support\Facades\DB;

/**
 * Entering results on the tournament day — docs/LEAGUE_RULES.md, section 11.
 *
 * - start(): the match is on the pitch (guests see "Na terenu", no score).
 * - finish(): final score. A draw always goes to 6 m penalties (čl. 4.13), so the penalties
 *   are required and decide the winner; in a group they only matter for the order.
 * - forfeit(): par-forfe 3:0 for the team that was ready (čl. 20.6); not for scorers.
 * - reopen(): fix a result, as long as nothing was drawn from it yet.
 */
final class MatchResult
{
    private const int FORFEIT_GOALS = 3;

    private const int MAX_GOALS = 99;

    public function start(GameMatch $match): void
    {
        $this->locked($match, function (GameMatch $match): void {
            if ($match->status !== MatchStatus::Scheduled) {
                throw new MatchException('Pokrenuti se može samo zakazana utakmica.');
            }

            $match->update(['status' => MatchStatus::InProgress]);
        });
    }

    public function finish(GameMatch $match, int $homeGoals, int $awayGoals, ?int $homePenalties = null, ?int $awayPenalties = null): void
    {
        $this->locked($match, function (GameMatch $match) use ($homeGoals, $awayGoals, $homePenalties, $awayPenalties): void {
            $this->ensureOpen($match);

            foreach ([$homeGoals, $awayGoals] as $goals) {
                if ($goals < 0 || $goals > self::MAX_GOALS) {
                    throw new MatchException('Rezultat nije ispravan.');
                }
            }

            $draw = $homeGoals === $awayGoals;

            if ($draw && ($homePenalties === null || $awayPenalties === null || $homePenalties < 0 || $awayPenalties < 0)) {
                throw new MatchException('Neriješeno: upiši rezultat penala sa 6 m.');
            }

            if ($draw && $homePenalties === $awayPenalties) {
                throw new MatchException('Penali se izvode dok jedna ekipa ne pobijedi.');
            }

            if (! $draw && ($homePenalties !== null || $awayPenalties !== null)) {
                throw new MatchException('Penali se upisuju samo kod neriješenog rezultata.');
            }

            $homeWins = $draw ? $homePenalties > $awayPenalties : $homeGoals > $awayGoals;

            $match->update([
                'home_score' => $homeGoals,
                'away_score' => $awayGoals,
                'home_penalties' => $draw ? $homePenalties : null,
                'away_penalties' => $draw ? $awayPenalties : null,
                'result_type' => MatchResultType::Played,
                'winner_entry_id' => $homeWins ? $match->home_entry_id : $match->away_entry_id,
                'status' => MatchStatus::Finished,
            ]);
        });
    }

    public function forfeit(GameMatch $match, int $winnerEntryId): void
    {
        $this->locked($match, function (GameMatch $match) use ($winnerEntryId): void {
            $this->ensureOpen($match);

            if (! in_array($winnerEntryId, [$match->home_entry_id, $match->away_entry_id], true)) {
                throw new MatchException('Pobjednik mora biti jedna od ekipa iz ove utakmice.');
            }

            $homeWins = $winnerEntryId === $match->home_entry_id;

            $match->update([
                'home_score' => $homeWins ? self::FORFEIT_GOALS : 0,
                'away_score' => $homeWins ? 0 : self::FORFEIT_GOALS,
                'home_penalties' => null,
                'away_penalties' => null,
                'result_type' => MatchResultType::Forfeit,
                'winner_entry_id' => $winnerEntryId,
                'status' => MatchStatus::Finished,
            ]);
        });
    }

    public function reopen(GameMatch $match): void
    {
        $this->locked($match, function (GameMatch $match): void {
            if ($match->status !== MatchStatus::Finished || $match->isBye()) {
                throw new MatchException('Ispraviti se može samo završena utakmica.');
            }

            $knockout = $match->tournament()->firstOrFail()->matches()
                ->whereIn('stage', [MatchStage::Knockout, MatchStage::ThirdPlace, MatchStage::Final]);

            $usedLater = $match->stage === MatchStage::Group
                ? $knockout->exists()
                : $knockout->where('round', '>', $match->round)->exists();

            if ($usedLater) {
                throw new MatchException('Sljedeći krug je već izvučen iz ovog rezultata. Ispravku može napraviti samo admin.');
            }

            $match->update([
                'result_type' => MatchResultType::Played,
                'winner_entry_id' => null,
                'status' => MatchStatus::InProgress,
            ]);
        });
    }

    private function ensureOpen(GameMatch $match): void
    {
        if ($match->isBye() || ! in_array($match->status, [MatchStatus::Scheduled, MatchStatus::InProgress], true)) {
            throw new MatchException('Rezultat se može upisati samo za utakmicu koja nije završena.');
        }
    }

    /**
     * Runs the change with the tournament locked, so a result and a draw never cross.
     *
     * @param  callable(GameMatch): void  $change
     */
    private function locked(GameMatch $match, callable $change): void
    {
        DB::transaction(function () use ($match, $change): void {
            $tournament = Tournament::query()->whereKey($match->tournament_id)->lockForUpdate()->firstOrFail();

            if ($tournament->status !== TournamentStatus::InProgress) {
                throw new MatchException('Rezultati se unose samo dok se turnir igra.');
            }

            $fresh = GameMatch::query()->whereKey($match->id)->firstOrFail();
            $change($fresh);
            $match->setRawAttributes($fresh->getAttributes(), true);
        });
    }
}
