<?php

namespace App\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;

/**
 * Knockout draw (žrijeb), one round at a time — docs/LEAGUE_RULES.md, section 9.
 *
 * - Every round is drawn after the previous one is finished, by the software (random)
 *   or by the delegate after a physical draw (manual).
 * - Odd number of teams: one team goes through without playing (bye). The software picks
 *   it at random; a team can have at most one bye per tournament (čl. 8.6).
 * - Re-entries play extra round-1 matches among themselves. With an odd number of them,
 *   the round-1 bye team plays one of them instead of going through (Q11, default).
 * - Two teams left: the final. Optionally a match for 3rd place between the two
 *   teams that lost the previous round.
 * - Tournaments with groups: round 1 is drawn from the teams that went through their groups
 *   (section 10), by draw or crosswise (1A–2B, 1B–2A).
 */
final class KnockoutDraw
{
    public function __construct(
        private readonly Tournament $tournament,
        private readonly Randomizer $randomizer = new Randomizer,
    ) {}

    /** What can be drawn now. */
    public function next(): DrawRound
    {
        $this->ensureCanDraw($this->tournament);

        $matches = $this->knockoutMatches();

        if ($matches->isEmpty() && $this->tournament->format === TournamentFormat::GroupsKnockout) {
            return new DrawRound(1, (new GroupStage($this->tournament))->qualifiers());
        }

        if ($matches->isEmpty()) {
            $entries = $this->registered()->reject(fn (TournamentTeam $entry): bool => $entry->is_reentry)->values();

            if ($entries->count() < 2) {
                throw new DrawException('Za žrijeb trebaju barem dvije prijavljene ekipe.');
            }

            return new DrawRound(1, $entries);
        }

        if ($matches->contains(fn (GameMatch $match): bool => $match->stage === MatchStage::Final)) {
            throw new DrawException('Finale je već izvučeno.');
        }

        $round = (int) $matches->max('round');

        $current = $matches->where('round', $round);

        if ($current->contains(fn (GameMatch $match): bool => $match->status !== MatchStatus::Finished || $match->winner_entry_id === null)) {
            throw new DrawException('Prvo unesi rezultate svih izvučenih utakmica.');
        }

        // Only now is it known which teams lost and may enter again.
        if ($round === 1 && ($reentries = $this->reentryDraw($matches)) !== null) {
            return $reentries;
        }

        $winners = TournamentTeam::query()
            ->whereKey($current->map(fn (GameMatch $match): int => (int) $match->winner_entry_id)->all())
            ->orderBy('id')
            ->get();

        return new DrawRound($round + 1, $winners);
    }

    /**
     * The software draws the pairs and, for an odd number, the team that goes through.
     *
     * @return Collection<int, GameMatch>
     */
    public function drawRandom(bool $thirdPlaceMatch = false): Collection
    {
        return $this->locked(function (DrawRound $draw) use ($thirdPlaceMatch): Collection {
            $ids = $this->randomizer->shuffleArray($this->ids($draw->entries));
            $bye = null;

            if ($draw->needsBye()) {
                $eligible = array_values(array_diff($ids, $this->entriesWithBye()));

                if ($eligible === []) {
                    throw new DrawException('Sve preostale ekipe su već imale slobodan prolaz. Parove unesi ručno po odluci Radne grupe.');
                }

                $bye = $eligible[$this->randomizer->getInt(0, count($eligible) - 1)];
                $ids = array_values(array_diff($ids, [$bye]));
            }

            return $this->create($draw, array_chunk($ids, 2), $bye, $thirdPlaceMatch);
        });
    }

    /**
     * Pairs from a physical draw, in the order they were drawn.
     *
     * @param  list<array{int, int}>  $pairs  entry ids [home, away]
     * @return Collection<int, GameMatch>
     */
    public function drawManual(array $pairs, ?int $byeEntryId = null, bool $thirdPlaceMatch = false): Collection
    {
        return $this->locked(function (DrawRound $draw) use ($pairs, $byeEntryId, $thirdPlaceMatch): Collection {
            $expected = $this->ids($draw->entries);
            $given = array_merge(...array_map(fn (array $pair): array => [$pair[0], $pair[1]], $pairs));

            if ($byeEntryId !== null) {
                $given[] = $byeEntryId;
            }

            if (count($given) !== count(array_unique($given))) {
                throw new DrawException('Ista ekipa je upisana više puta.');
            }

            sort($given);
            sort($expected);

            if ($given !== $expected) {
                throw new DrawException('Parovi moraju obuhvatiti tačno ekipe koje su u ovom krugu.');
            }

            if ($draw->needsBye() !== ($byeEntryId !== null)) {
                throw new DrawException($draw->needsBye()
                    ? 'Broj ekipa je neparan: odaberi ekipu koja prolazi bez igranja.'
                    : 'Broj ekipa je paran: nijedna ekipa ne prolazi bez igranja.');
            }

            if ($byeEntryId !== null && in_array($byeEntryId, $this->entriesWithBye(), true)) {
                throw new DrawException('Ova ekipa je već imala slobodan prolaz na ovom turniru.');
            }

            return $this->create($draw, $pairs, $byeEntryId, $thirdPlaceMatch);
        });
    }

    /**
     * First knockout round after the groups, crosswise: groups go in pairs (A–B, C–D...).
     * One team per group: 1A–1B. Two per group: 1A–2B and 1B–2A.
     *
     * @return Collection<int, GameMatch>
     */
    public function drawCrossGroups(): Collection
    {
        return $this->locked(function (DrawRound $draw): Collection {
            if (! $this->canDrawCrosswise()) {
                throw new DrawException('Unakrsni parovi su mogući samo za prvi krug poslije grupa, uz paran broj grupa i isti broj prolaznika (1 ili 2) u svakoj.');
            }

            $groups = $this->tournament->groups()->get()->values();
            $advance = (int) $groups->first()?->advance_count;

            $place = fn (int $groupId, int $position): int => (int) TournamentTeam::query()
                ->where('group_id', $groupId)
                ->where('group_position', $position)
                ->value('id');

            $pairs = [];
            foreach ($groups->chunk(2) as $pair) {
                [$first, $second] = $pair->values()->all();

                if ($advance === 1) {
                    $pairs[] = [$place($first->id, 1), $place($second->id, 1)];
                } else {
                    $pairs[] = [$place($first->id, 1), $place($second->id, 2)];
                    $pairs[] = [$place($second->id, 1), $place($first->id, 2)];
                }
            }

            return $this->create($draw, $pairs, null, false);
        });
    }

    /** First knockout round after an even number of groups with the same number going through. */
    public function canDrawCrosswise(): bool
    {
        if ($this->tournament->format !== TournamentFormat::GroupsKnockout || $this->knockoutMatches()->isNotEmpty()) {
            return false;
        }

        $groups = $this->tournament->groups()->get();
        $advance = (int) $groups->first()?->advance_count;

        return $groups->count() >= 2
            && $groups->count() % 2 === 0
            && $advance <= 2
            && $groups->every(fn (TournamentGroup $group): bool => $group->advance_count === $advance)
            && $this->placesTaken($groups->count() * $advance);
    }

    /** A team that never came leaves its place in the knockout empty, and then there are no pairs 1A–2B. */
    private function placesTaken(int $places): bool
    {
        try {
            return (new GroupStage($this->tournament))->qualifiers()->count() === $places;
        } catch (DrawException) {
            return false;
        }
    }

    /** With the final, when two matches were played in the round before it. */
    public function canAddThirdPlaceMatch(DrawRound $draw): bool
    {
        return $draw->isFinal() && $this->playedInRound($draw->round - 1)->count() === 2;
    }

    /** @return Collection<int, GameMatch> knockout matches of a round, byes left out */
    private function playedInRound(int $round): Collection
    {
        return $this->knockoutMatches()
            ->where('round', $round)
            ->reject(fn (GameMatch $match): bool => $match->isBye())
            ->values();
    }

    /**
     * Runs the draw with the tournament row locked, so a double tap cannot draw twice.
     *
     * @param  callable(DrawRound): Collection<int, GameMatch>  $callback
     * @return Collection<int, GameMatch>
     */
    private function locked(callable $callback): Collection
    {
        return DB::transaction(function () use ($callback): Collection {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();
            $this->ensureCanDraw($tournament);

            if ($tournament->format === TournamentFormat::GroupsKnockout && $this->knockoutMatches()->isEmpty()) {
                (new GroupStage($tournament))->close();
            }

            $matches = $callback($this->next());

            if ($tournament->status === TournamentStatus::Planned) {
                $tournament->update(['status' => TournamentStatus::InProgress]);
            }

            $this->tournament->setRawAttributes($tournament->getAttributes(), true);

            return $matches;
        });
    }

    /**
     * @param  array<int, array<int, int>>  $pairs
     * @return Collection<int, GameMatch>
     */
    private function create(DrawRound $draw, array $pairs, ?int $bye, bool $thirdPlaceMatch): Collection
    {
        $matchNo = (int) $this->tournament->matches()->reorder()->max('match_no');
        /** @var Collection<int, GameMatch> $created */
        $created = new Collection;

        if ($thirdPlaceMatch) {
            $created->push($this->thirdPlaceMatch($draw, ++$matchNo));
        }

        foreach ($pairs as $pair) {
            [$home, $away] = [$pair[0], $pair[1]];
            $replace = $draw->byeToReplace;

            // Odd number of re-entries: the round-1 bye team now plays a re-entry.
            if ($replace !== null && in_array($replace->home_entry_id, [$home, $away], true)) {
                $replace->update([
                    'away_entry_id' => $replace->home_entry_id === $home ? $away : $home,
                    'result_type' => MatchResultType::Played,
                    'winner_entry_id' => null,
                    'status' => MatchStatus::Scheduled,
                    'match_no' => ++$matchNo,
                ]);
                $created->push($replace);

                continue;
            }

            $created->push(GameMatch::create([
                'tournament_id' => $this->tournament->id,
                'stage' => $draw->isFinal() ? MatchStage::Final : MatchStage::Knockout,
                'round' => $draw->round,
                'match_no' => ++$matchNo,
                'home_entry_id' => $home,
                'away_entry_id' => $away,
                'result_type' => MatchResultType::Played,
                'status' => MatchStatus::Scheduled,
            ]));
        }

        if ($bye !== null) {
            $created->push(GameMatch::create([
                'tournament_id' => $this->tournament->id,
                'stage' => MatchStage::Knockout,
                'round' => $draw->round,
                'match_no' => ++$matchNo,
                'home_entry_id' => $bye,
                'away_entry_id' => null,
                'result_type' => MatchResultType::Bye,
                'winner_entry_id' => $bye,
                'status' => MatchStatus::Finished,
            ]));
        }

        return $created;
    }

    /** Match for 3rd place between the two teams that lost the round before the final. */
    private function thirdPlaceMatch(DrawRound $draw, int $matchNo): GameMatch
    {
        $played = $this->playedInRound($draw->round - 1);

        if (! $this->canAddThirdPlaceMatch($draw)) {
            throw new DrawException('Utakmica za 3. mjesto se igra samo uz finale, kad su u prethodnom krugu odigrane dvije utakmice.');
        }

        $losers = $played->map(fn (GameMatch $match): int => (int) ($match->winner_entry_id === $match->home_entry_id
            ? $match->away_entry_id
            : $match->home_entry_id))->values();

        return GameMatch::create([
            'tournament_id' => $this->tournament->id,
            'stage' => MatchStage::ThirdPlace,
            'round' => $draw->round,
            'match_no' => $matchNo,
            'home_entry_id' => $losers[0],
            'away_entry_id' => $losers[1],
            'result_type' => MatchResultType::Played,
            'status' => MatchStatus::Scheduled,
        ]);
    }

    /**
     * Re-entries registered after round 1 that have no match yet.
     *
     * @param  Collection<int, GameMatch>  $matches
     */
    private function reentryDraw(Collection $matches): ?DrawRound
    {
        $placed = $matches
            ->flatMap(fn (GameMatch $match): array => [$match->home_entry_id, $match->away_entry_id])
            ->filter()
            ->all();

        $reentries = $this->registered()
            ->filter(fn (TournamentTeam $entry): bool => $entry->is_reentry && ! in_array($entry->id, $placed, true))
            ->values();

        if ($reentries->isEmpty()) {
            return null;
        }

        $bye = null;

        if ($reentries->count() % 2 === 1) {
            $bye = $matches->first(fn (GameMatch $match): bool => $match->result_type === MatchResultType::Bye);
            $byeEntry = $bye?->homeEntry;

            if ($byeEntry instanceof TournamentTeam) {
                $reentries->push($byeEntry);
            }
        }

        return new DrawRound(1, $reentries, reentries: true, byeToReplace: $bye);
    }

    private function ensureCanDraw(Tournament $tournament): void
    {
        if (! in_array($tournament->status, [TournamentStatus::Planned, TournamentStatus::InProgress], true)) {
            throw new DrawException('Žrijeb je moguć samo dok se turnir igra.');
        }
    }

    /** @return Collection<int, GameMatch> */
    private function knockoutMatches(): Collection
    {
        return $this->tournament->matches()
            ->whereIn('stage', [MatchStage::Knockout, MatchStage::Final])
            ->orderBy('match_no')
            ->get();
    }

    /** @return Collection<int, TournamentTeam> teams confirmed on the day, in order of registration */
    private function registered(): Collection
    {
        return $this->tournament->registrations()
            ->where('status', RegistrationStatus::Registered)
            ->orderBy('id')
            ->get();
    }

    /** @return list<int> */
    private function entriesWithBye(): array
    {
        return array_values($this->tournament->matches()
            ->where('result_type', MatchResultType::Bye)
            ->pluck('home_entry_id')
            ->map(fn ($id): int => (int) $id)
            ->all());
    }

    /**
     * @param  Collection<int, TournamentTeam>  $entries
     * @return list<int>
     */
    private function ids(Collection $entries): array
    {
        return array_values($entries->map(fn (TournamentTeam $entry): int => $entry->id)->all());
    }
}
