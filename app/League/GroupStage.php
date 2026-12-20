<?php

namespace App\League;

use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * End of the group stage: final positions and the teams that go through — docs/LEAGUE_RULES.md, section 10.
 *
 * The order comes from GroupStandings. When teams are equal on every rule right at the line
 * between going through and going out, the admin (or delegate) decides the order with decide().
 */
final class GroupStage
{
    public function __construct(private readonly Tournament $tournament) {}

    /**
     * Teams that go through, group by group: A1, A2, B1, B2...
     *
     * @return Collection<int, TournamentTeam>
     */
    public function qualifiers(): Collection
    {
        $this->ensureFinished();

        /** @var Collection<int, TournamentTeam> $qualifiers */
        $qualifiers = new Collection;

        foreach ($this->tournament->groups()->get() as $group) {
            foreach (array_slice($this->order($group), 0, $group->advance_count) as $entry) {
                $qualifiers->push($entry);
            }
        }

        return $qualifiers;
    }

    /** Saves the final group positions. Called when the knockout stage is drawn. */
    public function close(): void
    {
        $this->ensureFinished();

        foreach ($this->tournament->groups()->get() as $group) {
            $this->save($this->order($group));
        }
    }

    /**
     * The admin decides the order of teams that are equal on every rule.
     *
     * @param  list<int>  $entryIds  the whole group, first to last
     */
    public function decide(TournamentGroup $group, array $entryIds): void
    {
        $this->ensureFinished();

        $rows = (new GroupStandings($group))->rows()->values();
        $computed = $rows->map(fn (GroupStandingRow $row): int => $row->entry->id)->all();

        $sortedGiven = $entryIds;
        $sortedComputed = $computed;
        sort($sortedGiven);
        sort($sortedComputed);

        if ($sortedGiven !== $sortedComputed) {
            throw new DrawException('Redoslijed mora sadržati tačno sve ekipe iz grupe.');
        }

        // Only teams that are tied with each other may change places.
        foreach ($entryIds as $position => $id) {
            if ($id === $computed[$position]) {
                continue;
            }

            $from = (int) array_search($id, $computed, true);
            $low = min($from, $position);
            $high = max($from, $position);

            for ($i = $low; $i < $high; $i++) {
                if (! $rows[$i]->tiedWithNext) {
                    throw new DrawException('Mijenjati mjesta mogu samo ekipe koje su potpuno izjednačene.');
                }
            }
        }

        $entries = $rows->keyBy(fn (GroupStandingRow $row): int => $row->entry->id);

        DB::transaction(fn () => $this->save(array_map(function (int $id) use ($entries): TournamentTeam {
            $row = $entries->get($id);
            assert($row instanceof GroupStandingRow);

            return $row->entry;
        }, $entryIds)));
    }

    /**
     * Saved positions if the group is closed, otherwise the computed order.
     *
     * @return list<TournamentTeam>
     */
    private function order(TournamentGroup $group): array
    {
        $rows = (new GroupStandings($group))->rows()->values();
        $entries = $rows->map(fn (GroupStandingRow $row): TournamentTeam => $row->entry);

        if ($entries->every(fn (TournamentTeam $entry): bool => $entry->group_position !== null)) {
            return array_values($entries->sortBy('group_position')->all());
        }

        $line = $group->advance_count - 1;
        $lastIn = $rows[$line] ?? null;

        if ($lastIn instanceof GroupStandingRow && $lastIn->tiedWithNext) {
            throw new DrawException("U grupi {$group->name} su ekipe potpuno izjednačene na mjestu za prolaz. Redoslijed mora odrediti admin.");
        }

        return array_values($entries->all());
    }

    /** @param  array<int, TournamentTeam>  $entries  first to last */
    private function save(array $entries): void
    {
        foreach (array_values($entries) as $index => $entry) {
            $entry->update(['group_position' => $index + 1]);
        }
    }

    private function ensureFinished(): void
    {
        $open = $this->tournament->matches()
            ->where('stage', MatchStage::Group)
            ->where('status', '!=', MatchStatus::Finished)
            ->exists();

        if ($open) {
            throw new DrawException('Prvo unesi rezultate svih utakmica u grupama.');
        }

        if (! $this->tournament->groups()->exists()) {
            throw new DrawException('Prvo izvuci grupe.');
        }
    }
}
