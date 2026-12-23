<?php

namespace App\League;

use App\Enums\CardType;
use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\MatchStatus;
use App\Models\Card;
use App\Models\Charge;
use App\Models\GameMatch;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who may play a match, and the red card fine — docs/LEAGUE_RULES.md, section 6.
 *
 * - Third yellow at a tournament: the player misses the team's next match (čl. 11.16).
 *   Two yellows in one match are a red card and do not count towards the three (default, Q20).
 * - Red card: 30 KM. Until somebody pays, neither the player nor the team may play (čl. 5.3, 10.16).
 *   Once it is paid the player may play the next match (default, Q19).
 * - A team that did not come to an earlier tournament does not play until it pays (čl. 20.6).
 */
final readonly class Discipline
{
    public const string YELLOWS = 'yellows';

    public const string FINE = 'fine';

    public function __construct(private GameMatch $match) {}

    /** @return array<int, string> player id → YELLOWS or FINE, for players of the team who may not play this match */
    public function unavailable(TournamentTeam $entry): array
    {
        $players = $entry->roster()->pluck('player_id')->all();

        // A fine from a later match says nothing about a match that is only being corrected.
        $owing = $this->match->isBeingCorrected()
            ? []
            : $this->unpaidFromOtherMatches()->whereIn('player_id', $players)->pluck('player_id')->all();
        $paused = array_intersect($this->pausedForYellows($entry), $players);

        return array_fill_keys($paused, self::YELLOWS) + array_fill_keys($owing, self::FINE);
    }

    /** @return list<TournamentTeam> teams of this match that may not play until a fine is paid */
    public function teamsOwing(): array
    {
        $entries = array_filter([$this->match->homeEntry, $this->match->awayEntry]);
        $owing = $this->unpaidFromOtherMatches()->whereIn('team_id', array_map(fn (TournamentTeam $entry): int => $entry->team_id, $entries))->pluck('team_id')->all();

        return array_values(array_filter($entries, fn (TournamentTeam $entry): bool => in_array($entry->team_id, $owing, true)));
    }

    /**
     * Unpaid fines to settle at this match: given in it, or keeping one of its teams or players out.
     *
     * @return Collection<int, Charge>
     */
    public function fines(): Collection
    {
        $entries = array_filter([$this->match->homeEntry, $this->match->awayEntry]);
        $players = array_merge(...array_map(fn (TournamentTeam $entry): array => $entry->roster()->pluck('player_id')->all(), array_values($entries)));

        return $this->unpaid()
            ->with(['player', 'team'])
            ->where(fn ($query) => $query
                ->where('match_id', $this->match->id)
                ->orWhereIn('team_id', array_map(fn (TournamentTeam $entry): int => $entry->team_id, $entries))
                ->orWhereIn('player_id', $players))
            ->orderBy('id')
            ->get();
    }

    /** Records the fine when the player is sent off, and takes it back when the card is undone. */
    public function updateFine(int $playerId, int $teamId, User $user): void
    {
        $charge = Charge::query()
            ->where('match_id', $this->match->id)
            ->where('player_id', $playerId)
            ->where('type', ChargeType::RedCard)
            ->first();

        if ($this->isSentOff($playerId)) {
            if ($charge === null) {
                $season = $this->match->tournament()->firstOrFail()->season()->firstOrFail();

                Charge::create([
                    'season_id' => $season->id,
                    'team_id' => $teamId,
                    'player_id' => $playerId,
                    'tournament_id' => $this->match->tournament_id,
                    'match_id' => $this->match->id,
                    'type' => ChargeType::RedCard,
                    'amount' => (float) $season->rule('red_card_fine'),
                    'status' => ChargeStatus::Unpaid,
                    'recorded_by' => $user->id,
                ]);
            }

            return;
        }

        if ($charge !== null && $charge->status !== ChargeStatus::Unpaid) {
            throw new MatchException('Kazna za ovaj crveni karton je već plaćena. Prvo u dijelu Uplate označi da nije plaćena.');
        }

        $charge?->delete();
    }

    public function isSentOff(int $playerId): bool
    {
        $cards = $this->match->cards()->where('player_id', $playerId)->get();

        return self::sentOff(
            $cards->where('type', CardType::Yellow)->count(),
            $cards->where('type', CardType::Red)->count(),
        );
    }

    public static function sentOff(int $yellows, int $reds): bool
    {
        return $reds > 0 || $yellows >= 2;
    }

    /**
     * Goes through the team's earlier matches here in playing order. A pause always covers the
     * very next match, so only what happened in the last one matters at the end.
     *
     * @return list<int> player ids
     */
    private function pausedForYellows(TournamentTeam $entry): array
    {
        $tournament = $this->match->tournament()->firstOrFail();
        $limit = max(1, (int) $tournament->season()->firstOrFail()->rule('yellow_cards_for_suspension'));
        $entries = $tournament->registrations()->where('team_id', $entry->team_id)->pluck('id')->all();

        $matchIds = $tournament->matches()
            ->where('match_no', '<', $this->match->match_no)
            ->where('status', MatchStatus::Finished)
            ->whereNotNull('away_entry_id')
            ->where(fn ($query) => $query->whereIn('home_entry_id', $entries)->orWhereIn('away_entry_id', $entries))
            ->pluck('id')
            ->all();

        $yellows = Card::query()
            ->whereIn('match_id', $matchIds)
            ->where('team_id', $entry->team_id)
            ->where('type', CardType::Yellow)
            ->get()
            ->groupBy('match_id');

        $total = [];
        $paused = [];

        foreach ($matchIds as $matchId) {
            $paused = [];
            $inMatch = array_count_values(($yellows->get($matchId) ?? collect())->pluck('player_id')->all());

            foreach ($inMatch as $playerId => $count) {
                if ($count >= 2) {
                    continue; // a red card, not two yellows
                }

                $total[$playerId] = ($total[$playerId] ?? 0) + 1;

                if ($total[$playerId] >= $limit) {
                    $total[$playerId] = 0;
                    $paused[] = (int) $playerId;
                }
            }
        }

        return $paused;
    }

    /**
     * Fines that keep somebody from playing: red cards, and not coming to another tournament.
     *
     * @return Builder<Charge>
     */
    private function unpaid(): Builder
    {
        return Charge::query()
            ->where('status', ChargeStatus::Unpaid)
            ->where(fn ($query) => $query
                ->where('type', ChargeType::RedCard)
                ->orWhere(fn ($query) => $query
                    ->where('type', ChargeType::NoShow)
                    ->where('tournament_id', '!=', $this->match->tournament_id)));
    }

    /** @return Builder<Charge> */
    private function unpaidFromOtherMatches(): Builder
    {
        return $this->unpaid()->where(fn ($query) => $query
            ->whereNull('match_id')
            ->orWhere('match_id', '!=', $this->match->id));
    }
}
