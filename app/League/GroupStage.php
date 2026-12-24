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
 * A result can be corrected after the knockout is drawn, as long as the same teams go through.
 */
final class GroupStage
{
    public function __construct(private readonly Tournament $tournament) {}

    /**
     * Teams that go through, group by group: A1, A2, B1, B2... A team that never came does not, so a
     * group may send fewer.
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
                if ($entry->status->tookPart()) {
                    $qualifiers->push($entry);
                }
            }
        }

        return $qualifiers;
    }

    /** Whether every group match is finished. */
    public function finished(): bool
    {
        return $this->tournament->groups()->exists() && ! $this->tournament->matches()
            ->where('stage', MatchStage::Group)
            ->where('status', '!=', MatchStatus::Finished)
            ->exists();
    }

    /**
     * The group table; when the order was decided or the group is closed, in that order.
     *
     * @return list<GroupStandingRow>
     */
    public function table(TournamentGroup $group): array
    {
        $rows = (new GroupStandings($group))->rows();

        return array_values(($this->isDecided($rows)
            ? $rows->sortBy(fn (GroupStandingRow $row): int => (int) $row->entry->group_position)
            : $rows)->all());
    }

    /**
     * Teams equal on every rule at the line between going through and going out, in the computed
     * order. Empty when there is nothing to decide (yet).
     *
     * @return list<TournamentTeam>
     */
    public function tie(TournamentGroup $group): array
    {
        $rows = (new GroupStandings($group))->rows()->values();
        $line = $group->advance_count - 1;

        if (! $this->finished() || ! $this->tiedAtLine($rows->get($line))) {
            return [];
        }

        $first = $line;
        while ($rows->get($first)?->tiedWithPrevious) {
            $first--;
        }

        $last = $line;
        while ($rows->get($last)?->tiedWithNext) {
            $last++;
        }

        return array_values($rows->slice($first, $last - $first + 1)->map(fn (GroupStandingRow $row): TournamentTeam => $row->entry)->all());
    }

    /**
     * The delegate says in which order the tied teams are (earlier years, lots — čl. 3.13).
     *
     * @param  list<int>  $entryIds  exactly the teams of tie(), better one first
     */
    public function decideTie(TournamentGroup $group, array $entryIds): void
    {
        $tied = array_map(fn (TournamentTeam $entry): int => $entry->id, $this->tie($group));

        if ($tied === [] || count($entryIds) !== count($tied) || array_diff($tied, $entryIds) !== []) {
            throw new DrawException('Poredaj tačno one ekipe koje su izjednačene.');
        }

        if ($this->tournament->matches()->where('stage', '!=', MatchStage::Group)->exists()) {
            throw new DrawException('Kup dio je već izvučen, pa se poredak u grupi više ne mijenja.');
        }

        $order = [];
        foreach ((new GroupStandings($group))->rows() as $row) {
            $order[] = in_array($row->entry->id, $tied, true) ? (int) array_shift($entryIds) : $row->entry->id;
        }

        $this->decide($group, $order);
    }

    /** Among teams that never came there is nothing to decide. */
    private function tiedAtLine(?GroupStandingRow $lastIn): bool
    {
        return $lastIn !== null && $lastIn->tiedWithNext && $lastIn->entry->status->tookPart();
    }

    /** @param  Collection<int, GroupStandingRow>  $rows */
    private function isDecided(Collection $rows): bool
    {
        return $rows->isNotEmpty() && $rows->every(fn (GroupStandingRow $row): bool => $row->entry->group_position !== null);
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
     * A group result was corrected after close(): saves the new positions. Teams that are equal
     * keep the order they had. The teams that went through cannot change any more.
     */
    public function correct(): void
    {
        if (! $this->finished()) {
            return; // another group match is being corrected too; the last one checks everything
        }

        foreach ($this->tournament->groups()->get() as $group) {
            $rows = (new GroupStandings($group))->rows()->values();
            $order = [];
            $place = 0;

            foreach ($rows as $row) {
                $place += $row->tiedWithPrevious ? 0 : 1;
                $order[$row->entry->id] = [$place, (int) $row->entry->group_position];
            }

            $entries = $rows->map(fn (GroupStandingRow $row): TournamentTeam => $row->entry);
            $corrected = $entries->sortBy(fn (TournamentTeam $entry): array => $order[$entry->id])->values();
            $wentThrough = $entries->filter(fn (TournamentTeam $entry): bool => $entry->group_position <= $group->advance_count);

            if ($corrected->take($group->advance_count)->pluck('id')->diff($wentThrough->pluck('id'))->isNotEmpty()) {
                throw new MatchException("S ovim rezultatom bi iz grupe {$group->name} prošla druga ekipa, a kup dio je već izvučen. Provjeri upisane golove.");
            }

            $this->save($corrected->all());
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

        if ($this->isDecided($rows)) {
            return array_values($entries->sortBy('group_position')->all());
        }

        $line = $group->advance_count - 1;
        $lastIn = $rows[$line] ?? null;

        if ($this->tiedAtLine($lastIn)) {
            throw new DrawException("U grupi {$group->name} su ekipe potpuno izjednačene na mjestu za prolaz. Prvo odredi ko je bolji.");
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
        if (! $this->tournament->groups()->exists()) {
            throw new DrawException('Prvo izvuci grupe.');
        }

        if (! $this->finished()) {
            throw new DrawException('Prvo unesi rezultate svih utakmica u grupama.');
        }
    }
}
