<?php

namespace App\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStatus;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Season;
use App\Models\Tournament;
use App\Models\TournamentPlayer;

/**
 * Public profile of one player: his tournaments, teams and goals.
 *
 * Goals count as everywhere for guests: only finished matches, no own goals and no forfeits.
 * Unlike the season's scorers, tournaments the league has not approved yet are included.
 *
 * @phpstan-import-type Summary from TournamentPage
 *
 * @phpstan-type PlayedTournament array{tournament: Summary, season: int, teamId: int, team: string, goals: int}
 */
final class PlayerPage
{
    /** @var list<PlayedTournament>|null */
    private ?array $tournaments = null;

    public function __construct(private readonly Player $player) {}

    /** @return list<PlayedTournament> latest first */
    public function tournaments(): array
    {
        if ($this->tournaments !== null) {
            return $this->tournaments;
        }

        $goals = $this->goalsByTournament();
        $entries = $this->player->rosterEntries()
            ->with(['tournament.season', 'registration.team'])
            ->get()
            ->sortByDesc(fn (TournamentPlayer $entry): string => (string) $entry->tournament?->starts_on->toDateString());

        $this->tournaments = [];
        foreach ($entries as $entry) {
            if ($entry->tournament instanceof Tournament) {
                $this->tournaments[] = [
                    'tournament' => (new TournamentPage($entry->tournament))->summary(),
                    'season' => (int) $entry->tournament->season?->year,
                    'teamId' => (int) $entry->registration?->team_id,
                    'team' => (string) $entry->registration?->team?->name,
                    'goals' => $goals[$entry->tournament->id] ?? 0,
                ];
            }
        }

        return $this->tournaments;
    }

    /** @return array{goals: int, tournaments: int} tournaments he is only registered for do not count */
    public function totals(): array
    {
        $played = $this->played();

        return ['goals' => array_sum(array_column($played, 'goals')), 'tournaments' => count($played)];
    }

    /** @return list<array{id: int, name: string, goals: int, tournaments: int}> most goals first */
    public function teams(): array
    {
        $teams = [];
        foreach ($this->played() as $row) {
            $teams[$row['teamId']] ??= ['id' => $row['teamId'], 'name' => $row['team'], 'goals' => 0, 'tournaments' => 0];
            $teams[$row['teamId']]['goals'] += $row['goals'];
            $teams[$row['teamId']]['tournaments']++;
        }

        usort($teams, fn (array $a, array $b): int => [$b['goals'], $b['tournaments']] <=> [$a['goals'], $a['tournaments']]);

        return $teams;
    }

    /** Place among the scorers of the season guests see now; null when he has no goal in it yet. */
    public function rank(?Season $season): ?int
    {
        if ($season === null) {
            return null;
        }

        return array_column((new SeasonPage($season))->scorers(), 'rank', 'id')[$this->player->id] ?? null;
    }

    /** @return list<PlayedTournament> */
    private function played(): array
    {
        return array_values(array_filter($this->tournaments(), fn (array $row): bool => $row['tournament']['status'] !== 'planned'));
    }

    /** @return array<int, int> tournament id → goals */
    private function goalsByTournament(): array
    {
        $goals = Goal::query()
            ->where('player_id', $this->player->id)
            ->where('is_own_goal', false)
            ->whereHas('match', fn ($query) => $query
                ->where('status', MatchStatus::Finished)
                ->where('result_type', '!=', MatchResultType::Forfeit))
            ->with('match')
            ->get();

        $byTournament = [];
        foreach ($goals as $goal) {
            $id = (int) $goal->match?->tournament_id;
            $byTournament[$id] = ($byTournament[$id] ?? 0) + 1;
        }

        return $byTournament;
    }
}
