<?php

namespace App\League;

use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Search on the home page: tournaments, teams and players of one season.
 * "saric" also finds "Šarić": most people type without č, ć, š, ž and đ.
 *
 * @phpstan-import-type Summary from TournamentPage
 */
final readonly class GuestSearch
{
    private const int LIMIT = 6;

    public function __construct(private Season $season, private string $text) {}

    /** @return array{text: string, tournaments: list<Summary>, teams: list<array{id: int, name: string, rank: int|null, points: int}>, players: list<array{id: int, name: string, team: string, goals: int}>} */
    public function results(): array
    {
        $long = mb_strlen(trim($this->text)) >= 2;

        return [
            'text' => $this->text,
            'tournaments' => $long ? $this->tournaments() : [],
            'teams' => $long ? $this->teams() : [],
            'players' => $long ? $this->players() : [],
        ];
    }

    /** @return list<Summary> */
    private function tournaments(): array
    {
        $query = Tournament::query()->where('season_id', $this->season->id)->orderBy('starts_on');
        $found = [];

        foreach ($this->matching($query, 'name')->limit(self::LIMIT)->get() as $tournament) {
            $found[] = (new TournamentPage($tournament))->summary();
        }

        return $found;
    }

    /** @return list<array{id: int, name: string, rank: int|null, points: int}> */
    private function teams(): array
    {
        $query = Team::query()
            ->whereHas('registrations.tournament', fn ($query) => $query->where('season_id', $this->season->id))
            ->orderBy('name');
        $table = array_column((new SeasonPage($this->season))->table(), null, 'teamId');
        $found = [];

        foreach ($this->matching($query, 'name')->limit(self::LIMIT)->get() as $team) {
            $row = $table[$team->id] ?? null;
            $found[] = ['id' => $team->id, 'name' => $team->name, 'rank' => $row['rank'] ?? null, 'points' => $row['points'] ?? 0];
        }

        return $found;
    }

    /** @return list<array{id: int, name: string, team: string, goals: int}> */
    private function players(): array
    {
        $query = Player::query()
            ->whereHas('rosterEntries.tournament', fn ($query) => $query->where('season_id', $this->season->id))
            ->orderBy('last_name')
            ->orderBy('first_name');
        $players = $this->matching($query, "concat(first_name, ' ', last_name, ' ', first_name)")->limit(self::LIMIT)->get();

        $page = new SeasonPage($this->season);
        $goals = array_column($page->scorers(), 'goals', 'id');
        $teams = $page->teamsOfPlayers($players->modelKeys());
        $found = [];

        foreach ($players as $player) {
            $found[] = ['id' => $player->id, 'name' => $player->full_name, 'team' => $teams[$player->id] ?? '', 'goals' => $goals[$player->id] ?? 0];
        }

        return $found;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $column
     * @return Builder<TModel>
     */
    private function matching(Builder $query, string $column): Builder
    {
        return $query->whereRaw(
            "translate({$column}, 'ČĆŠŽĐčćšžđ', 'CCSZDccszd') ilike translate(?, 'ČĆŠŽĐčćšžđ', 'CCSZDccszd')",
            ['%'.addcslashes(trim($this->text), '%_\\').'%'],
        );
    }
}
