<?php

namespace App\League;

use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\SeasonStatus;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Models\GameMatch;
use App\Models\Season;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * What guests see of one season: league table, scorers, teams and the list of tournaments.
 * The table and the scorers change only when the league approves a tournament, so they are cached.
 *
 * @phpstan-import-type Summary from TournamentPage
 *
 * @phpstan-type TableRow array{teamId: int, rank: int, name: string, tournaments: int, points: int, finals: bool}
 * @phpstan-type ScorerRow array{id: int, rank: int, name: string, team: string|null, goals: int}
 * @phpstan-type TeamRow array{id: int, name: string, place: string|null, rank: int|null, points: int}
 * @phpstan-type TournamentRow array{id: int, name: string, location: string, dates: string, status: string, teams: int, winner: string|null}
 */
final class SeasonPage
{
    private const int CACHE_MINUTES = 5;

    public function __construct(private readonly Season $season) {}

    /** The season guests see first: the active one, otherwise the last one in which something was played. */
    public static function current(): ?Season
    {
        return Season::query()->where('status', SeasonStatus::Active)->latest('year')->first()
            ?? Season::query()->whereHas('tournaments', self::started(...))->latest('year')->first()
            ?? Season::query()->latest('year')->first();
    }

    /** The season itself, or an earlier one until its first tournament is approved: the home page never shows an empty table if there is one to show. */
    public static function withTable(Season $season): Season
    {
        return Season::query()
            ->where('year', '<=', $season->year)
            ->whereHas('tournaments', fn (Builder $query) => $query
                ->where('type', TournamentType::Regular)
                ->where('status', TournamentStatus::Approved))
            ->latest('year')
            ->first() ?? $season;
    }

    /** @return list<int> years guests can choose, latest first */
    public static function years(): array
    {
        return array_values(Season::query()
            ->where(fn (Builder $query) => $query
                ->where('status', '!=', SeasonStatus::Draft)
                ->orWhereHas('tournaments', self::started(...)))
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn ($year): int => (int) $year)
            ->all());
    }

    /** @param  Builder<Tournament>  $query */
    private static function started(Builder $query): void
    {
        $query->where('status', '!=', TournamentStatus::Planned);
    }

    /** @return list<TableRow> */
    public function table(): array
    {
        return Cache::remember($this->cacheKey('table'), now()->addMinutes(self::CACHE_MINUTES), function (): array {
            $places = (int) $this->season->rule('finals_team_count');
            $attendance = (float) $this->season->rule('finals_min_attendance_pct');
            $played = $this->season->tournaments()->reorder()
                ->where('type', TournamentType::Regular)
                ->where('status', TournamentStatus::Approved)
                ->count();
            $rows = [];

            foreach ((new LeagueTable($this->season))->rows() as $row) {
                // The best teams that also played enough tournaments (čl. 2.7, 7.6). Counted on the
                // tournaments played so far; of the whole calendar nobody has 33 % before summer.
                $enough = $played > 0 && $row->participations / $played * 100 >= $attendance;
                $finals = $enough && $places-- > 0;

                $rows[] = [
                    'teamId' => $row->team->id,
                    'rank' => $row->rank,
                    'name' => $row->team->name,
                    'tournaments' => $row->participations,
                    'points' => $row->points,
                    'finals' => $finals,
                ];
            }

            return $rows;
        });
    }

    /**
     * Without a team, because a player may score for several in one season. Only players with the
     * same name get the last one, to tell them apart.
     *
     * @return list<ScorerRow>
     */
    public function scorers(): array
    {
        return Cache::remember($this->cacheKey('scorers'), now()->addMinutes(self::CACHE_MINUTES), function (): array {
            $scorers = (new TopScorers($this->season))->rows();
            $names = $scorers->countBy(fn (TopScorerRow $row): string => $row->player->full_name);
            $shared = $scorers->filter(fn (TopScorerRow $row): bool => $names->get($row->player->full_name) > 1);
            $teams = $this->teamsOfPlayers($shared->map(fn (TopScorerRow $row): int => $row->player->id)->all());

            return array_values($scorers->map(fn (TopScorerRow $row): array => [
                'id' => $row->player->id,
                'rank' => $row->rank,
                'name' => $row->player->full_name,
                'team' => $teams[$row->player->id] ?? null,
                'goals' => $row->goals,
            ])->all());
        });
    }

    /** @return list<TeamRow> every team that registered this season, by name */
    public function teams(): array
    {
        $table = array_column($this->table(), null, 'teamId');
        $teams = [];

        $entries = TournamentTeam::query()
            ->whereHas('tournament', fn ($query) => $query->where('season_id', $this->season->id))
            ->with('team')
            ->get();

        foreach ($entries as $entry) {
            if ($entry->team !== null) {
                $row = $table[$entry->team_id] ?? null;
                $teams[$entry->team_id] = [
                    'id' => $entry->team_id,
                    'name' => $entry->team->name,
                    'place' => $entry->team->place,
                    'rank' => $row['rank'] ?? null,
                    'points' => $row['points'] ?? 0,
                ];
            }
        }

        usort($teams, fn (array $a, array $b): int => Str::ascii($a['name']) <=> Str::ascii($b['name']));

        return $teams;
    }

    /** @return list<TournamentRow> in calendar order */
    public function tournaments(): array
    {
        $tournaments = $this->season->tournaments()
            ->reorder('starts_on')
            ->orderBy('ordinal')
            ->withCount(['registrations as team_count' => fn ($query) => $query->where('is_reentry', false)])
            ->get();

        $winners = [];
        $finals = GameMatch::query()
            ->whereIn('tournament_id', $tournaments->pluck('id')->all())
            ->where('stage', MatchStage::Final)
            ->where('status', MatchStatus::Finished)
            ->with('winnerEntry.team')
            ->get();

        foreach ($finals as $final) {
            $winners[$final->tournament_id] = $final->winnerEntry?->displayName();
        }

        $rows = [];
        foreach ($tournaments as $tournament) {
            $rows[] = [
                ...(new TournamentPage($tournament))->summary(),
                'teams' => (int) $tournament->getAttribute('team_count'),
                'winner' => $winners[$tournament->id] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * The team each player played for last this season.
     *
     * @param  array<int, int>  $playerIds
     * @return array<int, string> player id → team name
     */
    public function teamsOfPlayers(array $playerIds): array
    {
        $entries = TournamentPlayer::query()
            ->whereIn('player_id', $playerIds)
            ->whereHas('tournament', fn ($query) => $query->where('season_id', $this->season->id))
            ->with(['registration.team', 'tournament'])
            ->get()
            ->sortBy(fn (TournamentPlayer $entry): string => (string) $entry->tournament?->starts_on->toDateString());

        $teams = [];
        foreach ($entries as $entry) {
            $teams[$entry->player_id] = (string) $entry->registration?->team?->name;
        }

        return $teams;
    }

    /** A new key as soon as a tournament is approved (or taken back) or points are adjusted. */
    private function cacheKey(string $part): string
    {
        $approved = $this->season->tournaments()->reorder()->where('status', TournamentStatus::Approved);
        $version = implode('-', [
            $approved->count(),
            (string) $approved->max('approved_at'),
            $this->season->tournaments()->reorder()->count(),
            $this->season->pointAdjustments()->count(),
            (string) $this->season->pointAdjustments()->max('updated_at'),
            implode('.', $this->season->tie_order ?? []),
        ]);

        return "guest:{$part}:{$this->season->id}:".md5($version);
    }
}
