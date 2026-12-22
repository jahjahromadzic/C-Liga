<?php

namespace App\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStatus;
use App\Enums\TournamentType;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Season;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;

/**
 * Top scorers of one season (docs/LEAGUE_RULES.md, section 3; čl. 18.6, 5.13, 11.13).
 *
 * - Only goals from approved regular tournaments (the first phase, not the Finale).
 * - Own goals and goals from forfeits (par-forfe) never count for a scorer.
 * - Order: more goals → fewer matches (every scheduled match of the player's team where
 *   he was on the roster) → name. The remaining tie-breaks of čl. 11.13 (goals in more
 *   important matches, better-placed team) are decided by the admin when awards are given.
 */
final class TopScorers
{
    public function __construct(private readonly Season $season) {}

    /** @return Collection<int, TopScorerRow> ordered by rank */
    public function rows(): Collection
    {
        $tournamentIds = $this->season->tournaments()
            ->where('type', TournamentType::Regular)
            ->get()
            ->filter(fn (Tournament $tournament): bool => $tournament->isApproved())
            ->pluck('id')
            ->all();

        $goals = Goal::query()
            ->where('is_own_goal', false)
            ->whereNotNull('player_id')
            ->whereHas('match', fn ($query) => $query
                ->whereIn('tournament_id', $tournamentIds)
                ->where('status', MatchStatus::Finished)
                ->where('result_type', '!=', MatchResultType::Forfeit))
            ->selectRaw('player_id, count(*) as total')
            ->groupBy('player_id')
            ->pluck('total', 'player_id')
            ->map(fn ($total): int => (int) $total)
            ->all();

        $players = Player::query()->whereKey(array_keys($goals))->get()->keyBy('id');

        $rows = [];
        foreach ($goals as $playerId => $total) {
            $player = $players->get($playerId);

            if ($player instanceof Player) {
                $rows[] = ['player' => $player, 'goals' => $total, 'matches' => $this->matchesPlayed($player->id, $tournamentIds)];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$b['goals'], $a['matches'], $a['player']->last_name, $a['player']->first_name]
            <=> [$a['goals'], $b['matches'], $b['player']->last_name, $b['player']->first_name]);

        return collect($rows)->values()->map(fn (array $row, int $index): TopScorerRow => new TopScorerRow(
            player: $row['player'],
            rank: $index + 1,
            goals: $row['goals'],
            matches: $row['matches'],
        ));
    }

    /**
     * Finished matches (not byes) of every registration whose roster had this player.
     *
     * @param  array<int, int>  $tournamentIds
     */
    private function matchesPlayed(int $playerId, array $tournamentIds): int
    {
        $entryIds = TournamentPlayer::query()
            ->where('player_id', $playerId)
            ->whereIn('tournament_id', $tournamentIds)
            ->pluck('tournament_team_id')
            ->all();

        if ($entryIds === []) {
            return 0;
        }

        $entryIds = TournamentTeam::withReentries($entryIds);

        return GameMatch::query()
            ->where('status', MatchStatus::Finished)
            ->whereNotNull('away_entry_id')
            ->where(fn ($query) => $query
                ->whereIn('home_entry_id', $entryIds)
                ->orWhereIn('away_entry_id', $entryIds))
            ->count();
    }
}
