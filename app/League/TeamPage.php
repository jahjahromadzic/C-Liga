<?php

namespace App\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Public page of one team: place in the league, matches, tournaments and players.
 *
 * As everywhere for guests: only finished matches have a score, and never fines, debts or the
 * phone of the representative. Placement and points appear once the league approved the tournament.
 *
 * @phpstan-import-type Summary from TournamentPage
 * @phpstan-import-type PublicMatch from TournamentPage
 *
 * @phpstan-type PlayedTournament array{tournament: Summary, season: int, as: string|null, placement: int|null, points: int|null}
 */
final class TeamPage
{
    /** @var list<Tournament>|null */
    private ?array $tournaments = null;

    public function __construct(private readonly Team $team) {}

    /** @return array{rank: int, points: int}|null place in the table of the season guests see now */
    public function standing(?Season $season): ?array
    {
        if ($season === null) {
            return null;
        }

        $row = array_column((new SeasonPage($season))->table(), null, 'teamId')[$this->team->id] ?? null;

        return $row === null ? null : ['rank' => $row['rank'], 'points' => $row['points']];
    }

    /** @return array{tournaments: int, matches: int, wins: int, goals: int} in all seasons */
    public function totals(): array
    {
        $entries = $this->team->registrations()->pluck('id')->all();
        $matches = GameMatch::query()
            ->where('status', MatchStatus::Finished)
            ->whereNotNull('away_entry_id')
            ->where(fn (Builder $query) => $query->whereIn('home_entry_id', $entries)->orWhereIn('away_entry_id', $entries))
            ->with('tournament')
            ->get();

        $totals = [
            'tournaments' => count(array_filter(
                $this->registered(),
                fn (Tournament $tournament): bool => (new TournamentPage($tournament))->summary()['status'] !== 'planned',
            )),
            'matches' => $matches->count(),
            'wins' => 0,
            'goals' => 0,
        ];

        foreach ($matches as $match) {
            $home = in_array($match->home_entry_id, $entries, true);
            $totals['wins'] += in_array($match->winner_entry_id, $entries, true) ? 1 : 0;
            // An awarded 3:0 at the Finale is not counted (čl. 5.9).
            $totals['goals'] += $match->isForfeit() && $match->tournament?->isFinals() ? 0 : (int) ($home ? $match->home_score : $match->away_score);
        }

        return $totals;
    }

    /** @return list<PlayedTournament> latest first */
    public function tournaments(): array
    {
        $rows = [];

        foreach ($this->registered() as $tournament) {
            // A re-entry may have gone further, but only the first entry earns points (čl. 6.6).
            $entries = $tournament->registrations;
            $approved = $tournament->isApproved();
            $placements = array_filter($entries->pluck('placement')->all(), is_int(...));

            $rows[] = [
                'tournament' => (new TournamentPage($tournament))->summary(),
                'season' => (int) $tournament->season?->year,
                // Played with a sponsor in its name.
                'as' => ($sponsor = $entries->firstWhere('is_reentry', false)?->sponsor) === null
                    ? null
                    : (new TeamName($this->team->name))->with($sponsor),
                'placement' => $approved && $placements !== [] ? min($placements) : null,
                'points' => $approved ? (int) $entries->firstWhere('is_reentry', false)?->points : null,
            ];
        }

        return $rows;
    }

    /**
     * The team's matches at the last tournament that has a schedule: what a fan looks for first.
     *
     * @return array{tournament: Summary, matches: list<PublicMatch>}|null
     */
    public function lastMatches(): ?array
    {
        foreach ($this->registered() as $tournament) {
            $page = new TournamentPage($tournament);
            $matches = array_values(array_filter(
                $page->matches(),
                fn (array $match): bool => in_array($this->team->id, [$match['home']['teamId'], $match['away']['teamId']], true),
            ));

            if ($matches !== []) {
                return ['tournament' => $page->summary(), 'matches' => $matches];
            }
        }

        return null;
    }

    /**
     * Players on its lists in the last season it entered, with their goals for this team.
     *
     * @return array{season: int, rows: list<array{id: int, name: string, goals: int}>}|null
     */
    public function players(): ?array
    {
        $season = ($this->registered()[0] ?? null)?->season;

        if ($season === null) {
            return null;
        }

        $ofSeason = fn (Builder $query) => $query->where('season_id', $season->id);
        $goals = Goal::query()
            ->where('team_id', $this->team->id)
            ->where('is_own_goal', false)
            ->whereHas('match', fn (Builder $query) => $query
                ->where('status', MatchStatus::Finished)
                ->where('result_type', '!=', MatchResultType::Forfeit)
                ->whereHas('tournament', $ofSeason))
            ->pluck('player_id')
            ->countBy();

        $players = Player::query()
            ->whereIn('id', TournamentPlayer::query()
                ->whereHas('registration', fn (Builder $query) => $query->where('team_id', $this->team->id))
                ->whereHas('tournament', $ofSeason)
                ->select('player_id'))
            ->get();

        $rows = array_values($players->map(fn (Player $player): array => [
            'id' => $player->id,
            'name' => $player->full_name,
            'goals' => (int) $goals->get($player->id, 0),
        ])->all());

        usort($rows, fn (array $a, array $b): int => [$b['goals'], Str::ascii($a['name'])] <=> [$a['goals'], Str::ascii($b['name'])]);

        return ['season' => $season->year, 'rows' => $rows];
    }

    /** @return list<Tournament> with this team's registrations, latest first */
    private function registered(): array
    {
        if ($this->tournaments === null) {
            $ids = TournamentTeam::query()
                ->where('team_id', $this->team->id)
                ->where('status', RegistrationStatus::Registered)
                ->pluck('tournament_id')
                ->all();

            $this->tournaments = array_values(Tournament::query()
                ->whereKey($ids)
                ->with(['season', 'registrations' => fn ($query) => $query->where('team_id', $this->team->id)])
                ->orderByDesc('starts_on')
                ->orderByDesc('id')
                ->get()
                ->all());
        }

        return $this->tournaments;
    }
}
