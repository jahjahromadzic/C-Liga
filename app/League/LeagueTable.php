<?php

namespace App\League;

use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Models\GameMatch;
use App\Models\PointAdjustment;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;

/**
 * The league table of one season (docs/LEAGUE_RULES.md, section 2).
 *
 * total = points from approved regular tournaments (first entries only)
 *       + point adjustments of the season
 *       + full attendance bonus (+20) once every tournament of the season is approved
 *
 * Order (čl. 5.6): points → more better placings → more tournaments played
 *                  → head-to-head → goal difference. Still equal: a play-off or the Radna grupa
 *                  decides (Season::$tie_order); until then by name, and the Finale waits.
 */
final class LeagueTable
{
    /** @var array<int, array{team: Team|null, points: int, adjustments: int, tournaments: array<int, int>, placings: array<int, int>, for: int, against: int}> */
    private array $teams = [];

    /** @var array<int, array<int, int>> winner team id → loser team id → wins */
    private array $headToHead = [];

    private bool $seasonComplete = false;

    private int $calendarSize = 0;

    public function __construct(private readonly Season $season) {}

    /** @return Collection<int, LeagueTableRow> ordered by rank */
    public function rows(): Collection
    {
        $calendar = $this->season->tournaments()->where('type', TournamentType::Regular)->get();
        $approved = $calendar->filter(fn (Tournament $tournament): bool => $tournament->isApproved());
        $approvedIds = $approved->pluck('id')->all();
        $this->seasonComplete = $calendar->isNotEmpty() && $approved->count() === $calendar->count();
        $this->calendarSize = $calendar->count();

        $this->collectEntries($approvedIds);
        $this->collectMatches($approvedIds);
        $this->collectAdjustments();

        $finalsPct = (float) $this->season->rule('finals_min_attendance_pct');
        $teamIds = array_keys($this->teams);
        usort($teamIds, fn (int $a, int $b): int => $this->compare($a, $b));

        $rows = collect();

        foreach ($teamIds as $index => $teamId) {
            $data = $this->teams[$teamId];
            $participations = count($data['tournaments']);
            $bonus = $this->bonus($participations);

            $team = $data['team'] ?? Team::query()->findOrFail($teamId);
            $perTournament = $data['tournaments'];
            ksort($perTournament);

            $rows->push(new LeagueTableRow(
                team: $team,
                rank: $index + 1,
                points: $data['points'] + $data['adjustments'] + $bonus,
                tournamentPoints: $data['points'],
                adjustmentPoints: $data['adjustments'],
                bonus: $bonus,
                participations: $participations,
                placings: $data['placings'],
                perTournament: $perTournament,
                goalsFor: $data['for'],
                goalsAgainst: $data['against'],
                qualifiesForFinals: $this->calendarSize > 0 && $participations / $this->calendarSize * 100 >= $finalsPct,
            ));
        }

        return $rows;
    }

    /** @param  list<int>|array<int, int>  $tournamentIds */
    private function collectEntries(array $tournamentIds): void
    {
        $entries = TournamentTeam::query()
            ->whereIn('tournament_id', $tournamentIds)
            ->with('team')
            ->get();

        foreach ($entries as $entry) {
            // Re-entries and teams that did not take part earn nothing and are not a participation.
            if ($entry->is_reentry || ! $entry->status->tookPart()) {
                continue;
            }

            $row = $this->row($entry->team_id);
            $row['team'] = $entry->team;
            $row['points'] += $entry->points ?? 0;
            $row['tournaments'][$entry->tournament_id] = $entry->points ?? 0;

            if ($entry->placement !== null) {
                $row['placings'][$entry->placement] = ($row['placings'][$entry->placement] ?? 0) + 1;
            }

            $this->teams[$entry->team_id] = $row;
        }
    }

    /** @param  list<int>|array<int, int>  $tournamentIds */
    private function collectMatches(array $tournamentIds): void
    {
        $teamOfEntry = TournamentTeam::query()
            ->whereIn('tournament_id', $tournamentIds)
            ->pluck('team_id', 'id')
            ->all();

        $matches = GameMatch::query()
            ->whereIn('tournament_id', $tournamentIds)
            ->where('status', MatchStatus::Finished)
            ->whereNotNull('away_entry_id')
            ->get();

        foreach ($matches as $match) {
            $home = $teamOfEntry[$match->home_entry_id] ?? null;
            $away = $teamOfEntry[$match->away_entry_id] ?? null;

            if ($home === null || $away === null) {
                continue;
            }

            if ($match->home_score !== null && $match->away_score !== null) {
                $this->addGoals($home, $match->home_score, $match->away_score);
                $this->addGoals($away, $match->away_score, $match->home_score);
            }

            if ($match->winner_entry_id !== null) {
                $winner = $teamOfEntry[$match->winner_entry_id] ?? null;
                $loser = $winner === $home ? $away : $home;

                if ($winner !== null) {
                    $this->headToHead[$winner][$loser] = ($this->headToHead[$winner][$loser] ?? 0) + 1;
                }
            }
        }
    }

    private function collectAdjustments(): void
    {
        $adjustments = PointAdjustment::query()
            ->where('season_id', $this->season->id)
            // A penalty from a tournament counts with it, once the tournament is approved.
            ->where(fn ($query) => $query
                ->whereNull('tournament_id')
                ->orWhereHas('tournament', fn ($query) => $query->where('status', TournamentStatus::Approved)))
            ->selectRaw('team_id, sum(points) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        foreach ($adjustments as $teamId => $total) {
            $row = $this->row((int) $teamId);
            $row['adjustments'] += (int) $total;
            $this->teams[(int) $teamId] = $row;
        }
    }

    private function addGoals(int $teamId, int $for, int $against): void
    {
        $row = $this->row($teamId);
        $row['for'] += $for;
        $row['against'] += $against;
        $this->teams[$teamId] = $row;
    }

    /**
     * The team's running totals, or empty totals for a team not seen yet.
     * Only teams that played or have point adjustments appear in the table.
     *
     * @return array{team: Team|null, points: int, adjustments: int, tournaments: array<int, int>, placings: array<int, int>, for: int, against: int}
     */
    private function row(int $teamId): array
    {
        return $this->teams[$teamId] ?? [
            'team' => null,
            'points' => 0,
            'adjustments' => 0,
            'tournaments' => [],
            'placings' => [],
            'for' => 0,
            'against' => 0,
        ];
    }

    private function bonus(int $participations): int
    {
        return $this->seasonComplete && $participations === $this->calendarSize
            ? (int) $this->season->rule('full_attendance_bonus')
            : 0;
    }

    /**
     * Teams among the first $places (or the last of them and the next one) that are equal on every
     * rule and nobody has decided yet. Empty when the order is clear.
     *
     * @param  Collection<int, LeagueTableRow>  $rows  from rows(), best first; some may be left out
     * @return list<Team>
     */
    public function tie(Collection $rows, int $places): array
    {
        $teams = array_values($rows->map(fn (LeagueTableRow $row): Team => $row->team)->all());
        $equal = fn (int $index): bool => isset($teams[$index], $teams[$index + 1])
            && $this->byRules($teams[$index]->id, $teams[$index + 1]->id) === 0
            && $this->byDecision($teams[$index]->id, $teams[$index + 1]->id) === 0;

        for ($first = 0; $first < $places; $first++) {
            if (! $equal($first)) {
                continue;
            }

            $last = $first + 1;
            while ($equal($last)) {
                $last++;
            }

            return array_slice($teams, $first, $last - $first + 1);
        }

        return [];
    }

    private function compare(int $a, int $b): int
    {
        return $this->byRules($a, $b)
            ?: $this->byDecision($a, $b)
            ?: strcmp((string) $this->teams[$a]['team']?->name, (string) $this->teams[$b]['team']?->name);
    }

    /** What a play-off or the Radna grupa decided; a team that is not in the list is behind. */
    private function byDecision(int $a, int $b): int
    {
        $order = array_flip($this->season->tie_order ?? []);

        return ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX);
    }

    private function byRules(int $a, int $b): int
    {
        $teamA = $this->teams[$a];
        $teamB = $this->teams[$b];

        $total = fn (array $team): int => $team['points'] + $team['adjustments']
            + $this->bonus(count($team['tournaments']));

        // 1. points
        if (($cmp = $total($teamB) <=> $total($teamA)) !== 0) {
            return $cmp;
        }

        // 2. more better placings: more 1st places, then more 2nd places …
        $placements = array_unique([...array_keys($teamA['placings']), ...array_keys($teamB['placings'])]);
        sort($placements);
        foreach ($placements as $placement) {
            $cmp = ($teamB['placings'][$placement] ?? 0) <=> ($teamA['placings'][$placement] ?? 0);
            if ($cmp !== 0) {
                return $cmp;
            }
        }

        // 3. more tournaments played
        if (($cmp = count($teamB['tournaments']) <=> count($teamA['tournaments'])) !== 0) {
            return $cmp;
        }

        // 4. head-to-head: more wins against each other
        $winsA = $this->headToHead[$a][$b] ?? 0;
        $winsB = $this->headToHead[$b][$a] ?? 0;
        if (($cmp = $winsB <=> $winsA) !== 0) {
            return $cmp;
        }

        // 5. goal difference
        $diffA = $teamA['for'] - $teamA['against'];
        $diffB = $teamB['for'] - $teamB['against'];

        return $diffB <=> $diffA;
    }
}
