<?php

namespace App\League;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\PointAdjustmentReason;
use App\Enums\RegistrationStatus;
use App\Models\Charge;
use App\Models\GameMatch;
use App\Models\PointAdjustment;
use App\Models\TournamentTeam;
use App\Models\User;

/**
 * Entering results on the tournament day — docs/LEAGUE_RULES.md, section 11.
 *
 * - start(): the match is on the pitch (guests see "Na terenu", no score).
 * - finish(): final score. A draw always goes to 6 m penalties (čl. 4.13), so the penalties
 *   are required and decide the winner; in a group they only matter for the order.
 * - setFouls(): team fouls (čl. 18). A match can end without them, but the tournament is not sent.
 * - forfeit(): par-forfe 3:0 for the team that was ready (čl. 20.6); not for scorers. When that
 *   team already leads by more, its result stays and counts as played (čl. 7.11).
 * - noShow(): the same, plus the penalties when the team never came to the tournament.
 * - reopen(): fix a result. When the tournament already went on with it, goals, scorers and cards
 *   can still be fixed, but the winner (in a group: the teams that went through) must stay.
 */
final class MatchResult
{
    use ChangesMatch;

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

            $this->record($match, [
                'home_score' => $homeGoals,
                'away_score' => $awayGoals,
                'home_penalties' => $draw ? $homePenalties : null,
                'away_penalties' => $draw ? $awayPenalties : null,
                'result_type' => MatchResultType::Played,
                'winner_entry_id' => $homeWins ? $match->home_entry_id : $match->away_entry_id,
            ]);
        });
    }

    /** Team fouls of the whole match (čl. 18), for the Karton turnira. May be entered or fixed later. */
    public function setFouls(GameMatch $match, ?int $home, ?int $away): void
    {
        $this->locked($match, function (GameMatch $match) use ($home, $away): void {
            if ($match->status !== MatchStatus::Finished || $match->isBye() || $match->isForfeit()) {
                throw new MatchException('Prekršaji se upisuju samo za odigranu utakmicu.');
            }

            $match->update(['home_fouls' => $home, 'away_fouls' => $away]);
        });
    }

    public function forfeit(GameMatch $match, int $winnerEntryId): void
    {
        $this->locked($match, function (GameMatch $match) use ($winnerEntryId): void {
            $this->ensureOpen($match);

            if (! in_array($winnerEntryId, [$match->home_entry_id, $match->away_entry_id], true)) {
                throw new MatchException('Pobjednik mora biti jedna od ekipa iz ove utakmice.');
            }

            [$home, $away] = MatchSheet::score($match);
            $lead = $winnerEntryId === $match->home_entry_id ? $home - $away : $away - $home;

            if ($lead > self::FORFEIT_GOALS) {
                $this->record($match, [
                    'home_score' => $home,
                    'away_score' => $away,
                    'home_penalties' => null,
                    'away_penalties' => null,
                    'result_type' => MatchResultType::Played,
                    'winner_entry_id' => $winnerEntryId,
                ]);

                return;
            }

            $this->recordForfeit($match, $winnerEntryId);
        });
    }

    /**
     * A team did not turn up for its match: 3:0 for the other team. When the team has not played
     * at this tournament at all, it counts as absent: no points, and the penalties of čl. 20.6
     * (−1 point, 50 KM) are recorded. A team that leaves later only loses the match (Q15), and
     * for the Finale the admin decides (čl. 7.9: next season).
     */
    public function noShow(GameMatch $match, int $absentEntryId, User $user): void
    {
        $this->locked($match, function (GameMatch $match) use ($absentEntryId, $user): void {
            $this->ensureOpen($match);

            if (! in_array($absentEntryId, [$match->home_entry_id, $match->away_entry_id], true)) {
                throw new MatchException('Ekipa mora biti iz ove utakmice.');
            }

            if ($match->goals()->exists() || $match->cards()->exists()) {
                throw new MatchException('Utakmica ima upisane golove ili kartone, pa je ekipa došla. Izaberi predaju utakmice.');
            }

            $winner = $absentEntryId === $match->home_entry_id ? $match->away_entry_id : $match->home_entry_id;
            $this->recordForfeit($match, (int) $winner);

            $entry = TournamentTeam::query()->whereKey($absentEntryId)->firstOrFail();
            $tournament = $match->tournament()->firstOrFail();

            if (! $this->penalizesAbsence($match, $entry)) {
                return;
            }

            $season = $tournament->season()->firstOrFail();
            $entry->update(['status' => RegistrationStatus::NoShow]);

            PointAdjustment::create([
                'season_id' => $season->id,
                'team_id' => $entry->team_id,
                'tournament_id' => $tournament->id,
                'points' => (int) $season->rule('no_show_points'),
                'reason' => PointAdjustmentReason::NoShow,
                'created_by' => $user->id,
            ]);

            Charge::create([
                'season_id' => $season->id,
                'team_id' => $entry->team_id,
                'tournament_id' => $tournament->id,
                'match_id' => $match->id,
                'type' => ChargeType::NoShow,
                'amount' => (float) $season->rule('no_show_fine'),
                'status' => ChargeStatus::Unpaid,
                'recorded_by' => $user->id,
            ]);
        });
    }

    /** Whether noShow() for this team would also record the penalties of čl. 20.6. */
    public function penalizesAbsence(GameMatch $match, TournamentTeam $entry): bool
    {
        return $entry->status === RegistrationStatus::Registered
            && ! $match->tournament()->firstOrFail()->isFinals()
            && ! $this->wasPresent($match, $entry);
    }

    /** The tournament went on with this result: the next round is drawn, or the loser entered again. */
    private function isUsedLater(GameMatch $match): bool
    {
        $tournament = $match->tournament()->firstOrFail();
        $knockout = $tournament->matches()
            ->whereIn('stage', [MatchStage::Knockout, MatchStage::ThirdPlace, MatchStage::Final]);

        if ($match->stage === MatchStage::Group) {
            return $knockout->exists();
        }

        return $knockout->where('round', '>', $match->round)->exists()
            || $tournament->registrations()->whereIn('reentry_of_id', [$match->home_entry_id, $match->away_entry_id])->exists();
    }

    /** What has to stay as it is, in words for the delegate; null when this is not a correction. */
    public function correctionRule(GameMatch $match): ?string
    {
        if (! $match->isBeingCorrected()) {
            return null;
        }

        return 'Ispravljaš završenu utakmicu.'.match (true) {
            ! $this->isUsedLater($match) => '',
            $match->group_id !== null => ' Iz grupe moraju proći iste ekipe.',
            default => ' Pobjednik ostaje '.($match->winner_entry_id === $match->home_entry_id ? $match->homeEntry : $match->awayEntry)?->displayName().'.',
        };
    }

    public function reopen(GameMatch $match): void
    {
        $this->locked($match, function (GameMatch $match): void {
            if ($match->status !== MatchStatus::Finished || $match->isBye()) {
                throw new MatchException('Ispraviti se može samo završena utakmica.');
            }

            $this->cancelNoShow($match);

            // GameMatch::isBeingCorrected(): the winner stays.
            if ($this->isUsedLater($match)) {
                $match->update(['status' => MatchStatus::InProgress]);

                return;
            }

            if ($match->group_id !== null) {
                $this->forgetGroupOrder($match);
            }

            $match->update([
                'result_type' => MatchResultType::Played,
                'winner_entry_id' => null,
                'status' => MatchStatus::InProgress,
            ]);
        });
    }

    private function recordForfeit(GameMatch $match, int $winnerEntryId): void
    {
        $homeWins = $winnerEntryId === $match->home_entry_id;

        $this->record($match, [
            'home_score' => $homeWins ? self::FORFEIT_GOALS : 0,
            'away_score' => $homeWins ? 0 : self::FORFEIT_GOALS,
            'home_penalties' => null,
            'away_penalties' => null,
            'result_type' => MatchResultType::Forfeit,
            'winner_entry_id' => $winnerEntryId,
        ]);
    }

    /**
     * Saves the result, unless it would change something the tournament already went on with.
     *
     * @param  array<string, mixed>  $result
     */
    private function record(GameMatch $match, array $result): void
    {
        $before = $match->winner_entry_id;
        $match->update([...$result, 'status' => MatchStatus::Finished]);

        if ($before === null) {
            return; // not a correction, nothing depends on it yet
        }

        $usedLater = $this->isUsedLater($match);

        if ($match->group_id !== null) {
            if ($usedLater) {
                (new GroupStage($match->tournament()->firstOrFail()))->correct();
            } else {
                $this->forgetGroupOrder($match);
            }

            return;
        }

        if ($usedLater && $match->winner_entry_id !== $before) {
            $winner = TournamentTeam::query()->with('team')->whereKey($before)->firstOrFail();

            throw new MatchException("Pobjednik mora ostati {$winner->displayName()}, jer je turnir nastavljen s tim rezultatom.");
        }
    }

    /** A decision about tied teams was made from the old result. */
    private function forgetGroupOrder(GameMatch $match): void
    {
        TournamentTeam::query()->where('group_id', $match->group_id)->update(['group_position' => null]);
    }

    /**
     * Whether the team (first entry or re-entry) has another finished match at this tournament.
     * A win because the opponent did not come counts too; a bye does not. If the team itself had
     * not come to that match, it would already be marked as absent.
     */
    private function wasPresent(GameMatch $match, TournamentTeam $entry): bool
    {
        $entries = TournamentTeam::query()
            ->where('tournament_id', $entry->tournament_id)
            ->where('team_id', $entry->team_id)
            ->select('id');

        return GameMatch::query()
            ->where('status', MatchStatus::Finished)
            ->whereNotNull('away_entry_id')
            ->whereKeyNot($match->id)
            ->where(fn ($query) => $query->whereIn('home_entry_id', $entries)->orWhereIn('away_entry_id', $entries))
            ->exists();
    }

    /** The team did come after all: takes back everything noShow() recorded for this match. */
    private function cancelNoShow(GameMatch $match): void
    {
        $charge = Charge::query()->where('match_id', $match->id)->where('type', ChargeType::NoShow)->first();

        if ($charge === null) {
            return;
        }

        if ($charge->status !== ChargeStatus::Unpaid) {
            throw new MatchException('Kazna za nedolazak je već plaćena. Prvo u dijelu Uplate označi da nije plaćena.');
        }

        TournamentTeam::query()
            ->where('tournament_id', $match->tournament_id)
            ->where('team_id', $charge->team_id)
            ->where('status', RegistrationStatus::NoShow)
            ->update(['status' => RegistrationStatus::Registered]);

        PointAdjustment::query()
            ->where('tournament_id', $match->tournament_id)
            ->where('team_id', $charge->team_id)
            ->where('reason', PointAdjustmentReason::NoShow)
            ->delete();

        $charge->delete();
    }
}
