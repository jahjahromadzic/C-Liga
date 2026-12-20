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
 * Group draw (žrijeb grupa) and the round-robin schedule — docs/LEAGUE_RULES.md, section 10.
 *
 * - No seeds: every team is drawn. Random (software) or manual (physical draw).
 * - Groups are named A, B, C... and are as even as possible (14 teams in 4 groups: 4, 4, 3, 3).
 * - Everyone plays everyone in the group. The schedule alternates the groups kolo by kolo,
 *   so a team does not play two matches in a row when there is more than one group.
 */
final class GroupDraw
{
    private const int MIN_GROUP_SIZE = 2;

    public function __construct(
        private readonly Tournament $tournament,
        private readonly Randomizer $randomizer = new Randomizer,
    ) {}

    /**
     * @param  int  $advanceCount  teams per group that go to the knockout stage (1 or 2)
     * @return Collection<int, TournamentGroup>
     */
    public function drawRandom(int $groupCount, int $advanceCount): Collection
    {
        return $this->locked(function (Collection $entries) use ($groupCount, $advanceCount): Collection {
            if ($groupCount < 2) {
                throw new DrawException('Turnir s grupama mora imati barem dvije grupe.');
            }

            $ids = $this->randomizer->shuffleArray($entries->map(fn (TournamentTeam $entry): int => $entry->id)->all());
            $sizes = $this->sizes(count($ids), $groupCount);

            $groups = [];
            $offset = 0;
            foreach ($sizes as $index => $size) {
                $groups[$this->groupName($index)] = array_slice($ids, $offset, $size);
                $offset += $size;
            }

            return $this->create($groups, $advanceCount);
        });
    }

    /**
     * Groups from a physical draw: group name → entry ids in the drawn order.
     *
     * @param  array<string, list<int>>  $groups
     * @return Collection<int, TournamentGroup>
     */
    public function drawManual(array $groups, int $advanceCount): Collection
    {
        return $this->locked(function (Collection $entries) use ($groups, $advanceCount): Collection {
            if (count($groups) < 2) {
                throw new DrawException('Turnir s grupama mora imati barem dvije grupe.');
            }

            $given = array_merge(...array_values($groups));
            $expected = $entries->map(fn (TournamentTeam $entry): int => $entry->id)->all();

            if (count($given) !== count(array_unique($given))) {
                throw new DrawException('Ista ekipa je upisana u više grupa.');
            }

            sort($given);
            sort($expected);

            if ($given !== $expected) {
                throw new DrawException('U grupe moraju biti raspoređene tačno sve prijavljene ekipe.');
            }

            // Names are always A, B, C... in the order the groups were given.
            $named = [];
            foreach (array_values($groups) as $index => $ids) {
                $named[$this->groupName($index)] = $ids;
            }

            return $this->create($named, $advanceCount);
        });
    }

    /**
     * @param  callable(Collection<int, TournamentTeam>): Collection<int, TournamentGroup>  $callback
     * @return Collection<int, TournamentGroup>
     */
    private function locked(callable $callback): Collection
    {
        return DB::transaction(function () use ($callback): Collection {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();

            if ($tournament->format !== TournamentFormat::GroupsKnockout) {
                throw new DrawException('Ovaj turnir se ne igra po grupama.');
            }

            if (! in_array($tournament->status, [TournamentStatus::Planned, TournamentStatus::InProgress], true)) {
                throw new DrawException('Žrijeb je moguć samo dok se turnir igra.');
            }

            if ($tournament->groups()->exists() || $tournament->matches()->exists()) {
                throw new DrawException('Grupe su već izvučene.');
            }

            $entries = $tournament->registrations()
                ->where('status', RegistrationStatus::Registered)
                ->where('is_reentry', false)
                ->orderBy('id')
                ->get();

            $groups = $callback($entries);

            if ($tournament->status === TournamentStatus::Planned) {
                $tournament->update(['status' => TournamentStatus::InProgress]);
            }

            $this->tournament->setRawAttributes($tournament->getAttributes(), true);

            return $groups;
        });
    }

    /**
     * @param  array<string, array<int, int>>  $groups  group name → entry ids
     * @return Collection<int, TournamentGroup>
     */
    private function create(array $groups, int $advanceCount): Collection
    {
        if ($groups === []) {
            throw new DrawException('Turnir s grupama mora imati barem dvije grupe.');
        }

        $smallest = min(array_map('count', $groups));

        if ($smallest < self::MIN_GROUP_SIZE) {
            throw new DrawException('Svaka grupa mora imati barem dvije ekipe.');
        }

        if ($advanceCount < 1 || $advanceCount >= $smallest) {
            throw new DrawException('Broj ekipa koje prolaze mora biti manji od broja ekipa u najmanjoj grupi.');
        }

        /** @var Collection<int, TournamentGroup> $created */
        $created = new Collection;
        $schedules = [];

        foreach ($groups as $name => $ids) {
            $group = TournamentGroup::create([
                'tournament_id' => $this->tournament->id,
                'name' => $name,
                'advance_count' => $advanceCount,
            ]);

            TournamentTeam::query()->whereKey($ids)->update(['group_id' => $group->id]);

            $created->push($group);
            $schedules[$group->id] = self::roundRobin(array_values($ids));
        }

        $this->createMatches($schedules);

        return $created;
    }

    /**
     * Kolo 1 of every group, then kolo 2 of every group, and so on.
     *
     * @param  array<int, list<list<array{int, int}>>>  $schedules  group id → kola → pairs
     */
    private function createMatches(array $schedules): void
    {
        if ($schedules === []) {
            return;
        }

        $matchNo = 0;
        $rounds = max(array_map('count', $schedules));

        for ($round = 0; $round < $rounds; $round++) {
            foreach ($schedules as $groupId => $kola) {
                foreach ($kola[$round] ?? [] as [$home, $away]) {
                    GameMatch::create([
                        'tournament_id' => $this->tournament->id,
                        'group_id' => $groupId,
                        'stage' => MatchStage::Group,
                        'round' => $round + 1,
                        'match_no' => ++$matchNo,
                        'home_entry_id' => $home,
                        'away_entry_id' => $away,
                        'result_type' => MatchResultType::Played,
                        'status' => MatchStatus::Scheduled,
                    ]);
                }
            }
        }
    }

    /**
     * Round-robin by the circle method. With an odd number one team rests in every kolo.
     *
     * @param  list<int>  $ids
     * @return list<list<array{int, int}>> kola → pairs [home, away]
     */
    public static function roundRobin(array $ids): array
    {
        $slots = $ids;

        if (count($slots) % 2 === 1) {
            $slots[] = null; // the team drawn against "null" rests in that kolo
        }

        $n = count($slots);
        $kola = [];

        for ($round = 0; $round < $n - 1; $round++) {
            $pairs = [];

            for ($i = 0; $i < $n / 2; $i++) {
                $a = $slots[$i];
                $b = $slots[$n - 1 - $i];

                if ($a !== null && $b !== null) {
                    // Alternate home and away so nobody is always the home team.
                    $pairs[] = ($round + $i) % 2 === 0 ? [$a, $b] : [$b, $a];
                }
            }

            $kola[] = $pairs;

            // Keep the first slot, rotate the rest by one.
            $last = array_pop($slots);
            array_splice($slots, 1, 0, [$last]);
        }

        return $kola;
    }

    /**
     * As even as possible: the first groups get one team more.
     *
     * @return list<int>
     */
    private function sizes(int $teams, int $groups): array
    {
        $base = intdiv($teams, $groups);
        $extra = $teams % $groups;

        return array_map(fn (int $i): int => $base + ($i < $extra ? 1 : 0), range(0, $groups - 1));
    }

    private function groupName(int $index): string
    {
        return 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'[$index] ?? throw new DrawException('Previše grupa.');
    }
}
