<?php

namespace App\League;

use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tells players apart for the delegate — docs/LEAGUE_RULES.md, section 12.
 *
 * Two people may have the same first and last name, so the software never decides by the name.
 * It shows the teams each of them played for and a link to his profile; the delegate decides.
 */
final class KnownPlayers
{
    /**
     * Players with this name, also when it was typed without č, ć, š, ž and đ or the other way round.
     *
     * @return Collection<int, Player>
     */
    public static function sameName(string $firstName, string $lastName): Collection
    {
        $match = "lower(translate(first_name, 'ČĆŠŽĐčćšžđ', 'CCSZDccszd')) = lower(translate(?, 'ČĆŠŽĐčćšžđ', 'CCSZDccszd'))"
            ." and lower(translate(last_name, 'ČĆŠŽĐčćšžđ', 'CCSZDccszd')) = lower(translate(?, 'ČĆŠŽĐčćšžđ', 'CCSZDccszd'))";

        return Player::query()
            ->where(fn ($query) => $query
                ->whereRaw($match, [$firstName, $lastName])
                ->orWhereRaw($match, [$lastName, $firstName]))
            ->orderBy('id')
            ->get();
    }

    /** @return array{id: int, name: string, teams: list<string>, takenBy: string|null} takenBy: his team at this tournament */
    public static function describe(Player $player, Tournament $tournament): array
    {
        $entries = $player->rosterEntries->loadMissing('registration.team')->sortByDesc('id');
        $here = $entries->firstWhere('tournament_id', $tournament->id);

        $teams = $entries
            ->map(fn (TournamentPlayer $entry): string => (string) $entry->registration?->team?->name)
            ->filter()
            ->unique();

        return [
            'id' => $player->id,
            'name' => trim("{$player->last_name} {$player->first_name}"),
            'teams' => array_values($teams->all()),
            'takenBy' => $here === null ? null : (string) $here->registration?->team?->name,
        ];
    }
}
