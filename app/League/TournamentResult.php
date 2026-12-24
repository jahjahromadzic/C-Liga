<?php

namespace App\League;

use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Works out every entry's placing and points from the tournament's matches.
 * It only calculates; saving the result happens when the admin approves the tournament.
 *
 * Rules: docs/LEAGUE_RULES.md, section 1.
 *  - Every knockout or final match won is one round won; a bye counts as a won round.
 *  - Going through a group counts as two rounds for its winner and as one for the runner-up,
 *    as the league counted at every group tournament of 2026.
 *  - The match for 3rd place is not a round: its winner is third and gets the third-place bonus.
 *  - Without that match, the only loser of the semi-final round is third; if there are two,
 *    the admin chooses ($thirdPlaceEntryId), otherwise nobody gets the bonus.
 *  - Re-entries, disqualified, withdrawn and absent teams earn 0 points.
 *  - The Finale never gives league points.
 */
final class TournamentResult
{
    /** @var Collection<int, TournamentTeam> */
    private Collection $entries;

    /** @var Collection<int, GameMatch> */
    private Collection $matches;

    public function __construct(private readonly Tournament $tournament)
    {
        $this->entries = $tournament->registrations()->with('team')->get()->keyBy('id');
        $this->matches = $tournament->matches()
            ->where('status', MatchStatus::Finished)
            ->get();
    }

    /**
     * @param  int|null  $thirdPlaceEntryId  admin's choice when there is no match for 3rd place
     *                                       and two teams lost in the semi-final round
     * @return Collection<int, EntryResult> keyed by entry id, ordered by placement
     */
    public function calculate(?int $thirdPlaceEntryId = null): Collection
    {
        $knockoutWins = $this->knockoutWins();
        $roundsWon = $this->roundsWon($knockoutWins);
        [$goalsFor, $goalsAgainst] = $this->goals();
        $podium = $this->podium($thirdPlaceEntryId);
        $calculator = TournamentPoints::forSeason($this->tournament->season);

        $ordered = $this->entries->sortBy(fn (TournamentTeam $entry): array => [
            $podium[$entry->id] ?? 99,                                   // 1st, 2nd, 3rd, 4th first
            $this->groupOf($entry),                                      // then regular entries,
            -($knockoutWins[$entry->id] ?? 0),                           // further = better
            -($roundsWon[$entry->id] ?? 0),
            -(($goalsFor[$entry->id] ?? 0) - ($goalsAgainst[$entry->id] ?? 0)),
            -($goalsFor[$entry->id] ?? 0),
            $entry->id,
        ]);

        $results = collect();
        $placement = 0;

        foreach ($ordered as $entry) {
            $placement++;
            $isThird = ($podium[$entry->id] ?? null) === 3;
            $tookPart = $entry->status->tookPart();

            $points = $this->tournament->isFinals() || ! $tookPart
                ? 0
                : $calculator->calculate(
                    roundsWon: $roundsWon[$entry->id] ?? 0,
                    thirdPlace: $isThird,
                    reentry: $entry->is_reentry,
                );

            $results->put($entry->id, new EntryResult(
                entry: $entry,
                placement: $placement,
                roundsWon: $roundsWon[$entry->id] ?? 0,
                thirdPlace: $isThird,
                points: $points,
                goalsFor: $goalsFor[$entry->id] ?? 0,
                goalsAgainst: $goalsAgainst[$entry->id] ?? 0,
            ));
        }

        return $results;
    }

    /**
     * Entries that can be chosen as third when there is no match for 3rd place.
     *
     * @return list<int>
     */
    public function thirdPlaceCandidates(): array
    {
        if ($this->stageMatches(MatchStage::ThirdPlace)->isNotEmpty()) {
            return [];
        }

        $final = $this->stageMatches(MatchStage::Final)->first();

        if ($final === null) {
            return [];
        }

        $candidates = [];

        $semiFinals = $this->stageMatches(MatchStage::Knockout)->where('round', $final->round - 1);

        foreach ($semiFinals as $match) {
            $loser = $this->loserOf($match);

            if ($loser !== null) {
                $candidates[] = $loser;
            }
        }

        return $candidates;
    }

    /** @return array<int, int> entry id → knockout rounds won, byes included */
    private function knockoutWins(): array
    {
        $rounds = [];

        foreach ($this->matches as $match) {
            if (! in_array($match->stage, [MatchStage::Knockout, MatchStage::Final], true)) {
                continue;
            }

            $winner = $match->isBye() ? $match->home_entry_id : $match->winner_entry_id;

            if ($winner !== null) {
                $rounds[$winner] = ($rounds[$winner] ?? 0) + 1;
            }
        }

        return $rounds;
    }

    /**
     * Knockout rounds and the group stage together.
     *
     * @param  array<int, int>  $rounds
     * @return array<int, int> entry id → rounds won
     */
    private function roundsWon(array $rounds): array
    {
        $stage = new GroupStage($this->tournament);

        foreach ($this->tournament->groups()->get() as $group) {
            $winner = ($stage->table($group)[0] ?? null)?->entry->id;

            foreach ($this->entries->where('group_id', $group->id) as $entry) {
                // A team "went through" its group if it played a knockout or final match afterwards.
                if ($this->playedAfterGroups($entry->id)) {
                    $rounds[$entry->id] = ($rounds[$entry->id] ?? 0) + ($entry->id === $winner ? 2 : 1);
                }
            }
        }

        return $rounds;
    }

    /**
     * Placing of the top four: final winner 1, final loser 2, third 3, fourth 4.
     *
     * @return array<int, int> entry id → placement
     */
    private function podium(?int $thirdPlaceEntryId): array
    {
        $podium = [];

        $final = $this->stageMatches(MatchStage::Final)->first();
        if ($final !== null && $final->winner_entry_id !== null) {
            $podium[$final->winner_entry_id] = 1;
            if (($loser = $this->loserOf($final)) !== null) {
                $podium[$loser] = 2;
            }
        }

        $thirdMatch = $this->stageMatches(MatchStage::ThirdPlace)->first();
        if ($thirdMatch !== null && $thirdMatch->winner_entry_id !== null) {
            $podium[$thirdMatch->winner_entry_id] = 3;
            if (($loser = $this->loserOf($thirdMatch)) !== null) {
                $podium[$loser] = 4;
            }

            return $podium;
        }

        $candidates = $this->thirdPlaceCandidates();

        if ($thirdPlaceEntryId !== null && ! in_array($thirdPlaceEntryId, $candidates, true)) {
            throw new InvalidArgumentException('The chosen third-placed team did not lose in the semi-final round.');
        }

        $third = count($candidates) === 1 ? $candidates[0] : $thirdPlaceEntryId;

        if ($third !== null) {
            $podium[$third] = 3;
            foreach ($candidates as $candidate) {
                $podium[$candidate] ??= 4;
            }
        }

        return $podium;
    }

    /**
     * Sort group: 0 regular entries, 1 re-entries, 2 teams that did not take part.
     */
    private function groupOf(TournamentTeam $entry): int
    {
        return match (true) {
            ! $entry->status->tookPart() => 2,
            $entry->is_reentry => 1,
            default => 0,
        };
    }

    /** @return array{array<int, int>, array<int, int>} goals for, goals against */
    private function goals(): array
    {
        $for = [];
        $against = [];

        foreach ($this->matches as $match) {
            if ($match->isBye() || $match->home_score === null || $match->away_score === null) {
                continue;
            }

            if ($match->isForfeit() && $this->tournament->isFinals()) {
                continue; // čl. 5.9
            }

            $home = $match->home_entry_id;
            $away = (int) $match->away_entry_id;

            $for[$home] = ($for[$home] ?? 0) + $match->home_score;
            $against[$home] = ($against[$home] ?? 0) + $match->away_score;
            $for[$away] = ($for[$away] ?? 0) + $match->away_score;
            $against[$away] = ($against[$away] ?? 0) + $match->home_score;
        }

        return [$for, $against];
    }

    private function loserOf(GameMatch $match): ?int
    {
        if ($match->isBye() || $match->winner_entry_id === null) {
            return null;
        }

        return $match->winner_entry_id === $match->home_entry_id
            ? $match->away_entry_id
            : $match->home_entry_id;
    }

    private function playedAfterGroups(int $entryId): bool
    {
        return $this->matches->contains(fn (GameMatch $match): bool => $match->stage !== MatchStage::Group
            && in_array($entryId, [$match->home_entry_id, $match->away_entry_id], true));
    }

    /** @return Collection<int, GameMatch> */
    private function stageMatches(MatchStage $stage): Collection
    {
        return $this->matches->where('stage', $stage)->values();
    }
}
