<?php

namespace App\League;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\MatchResultType;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Models\Card;
use App\Models\Charge;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Season;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Players of one team at one tournament (spisak igrača) — docs/LEAGUE_RULES.md, sections 5 and 12.
 *
 * - At most 13 players; from the 11th on each one owes a fee of 50 KM (čl. 10.11).
 *   The limits are season rules. The fee follows the list: when a player is removed, the
 *   next one may become free again and his unpaid fee disappears.
 * - A player can be on one team's list per tournament (čl. 11.6).
 */
final class Roster
{
    private readonly Tournament $tournament;

    private readonly Season $season;

    public function __construct(
        private readonly TournamentTeam $entry,
        private readonly User $user,
    ) {
        $this->tournament = $entry->tournament()->firstOrFail();
        $this->season = $this->tournament->season()->firstOrFail();
    }

    public function add(Player $player, ?int $shirtNumber = null): void
    {
        $this->change(function () use ($player, $shirtNumber): void {
            $this->place($player, $shirtNumber);
        });
    }

    /** A player who is not in the league's register yet. The admin checks him later. */
    public function addNew(string $firstName, string $lastName, ?int $shirtNumber = null): void
    {
        $this->change(function () use ($firstName, $lastName, $shirtNumber): void {
            $this->place(Player::create([
                'first_name' => Str::squish($firstName),
                'last_name' => Str::squish($lastName),
                'created_by' => $this->user->id,
            ]), $shirtNumber);
        });
    }

    public function setShirtNumber(TournamentPlayer $row, ?int $shirtNumber): void
    {
        $this->change(function () use ($row, $shirtNumber): void {
            $this->ensureNumberIsFree($shirtNumber, $row->id);
            $row->update(['shirt_number' => $shirtNumber]);
        });
    }

    public function remove(TournamentPlayer $row): void
    {
        $this->change(function () use ($row): void {
            if (! $this->canRemovePlayers()) {
                throw new RegistrationException('Ekipa je već igrala na ovom turniru, pa igrača ne možeš ukloniti. Ako je upisan greškom, neka ga ukloni admin.');
            }

            $matches = $this->tournament->matches()->reorder()->select('id');

            if (Goal::query()->where('player_id', $row->player_id)->whereIn('match_id', $matches)->exists()
                || Card::query()->where('player_id', $row->player_id)->whereIn('match_id', $matches)->exists()) {
                throw new RegistrationException('Igrač ima upisan gol ili karton na ovom turniru, pa ga ne možeš ukloniti.');
            }

            $this->cancelFee($row->player_id);
            $row->delete();
        });
    }

    /**
     * Once the team has played, its players have played for it and cannot go to another team
     * (čl. 11.6). Only an admin may take out a player who was put on the list by mistake.
     */
    public function canRemovePlayers(): bool
    {
        if ($this->user->isAdmin()) {
            return true;
        }

        $entries = $this->tournament->registrations()->where('team_id', $this->entry->team_id)->select('id');

        return $this->tournament->matches()->reorder()
            ->whereIn('status', [MatchStatus::InProgress, MatchStatus::Finished])
            // Also a match that was given up; not one to which a team did not come.
            ->where('result_type', '!=', MatchResultType::Bye)
            ->whereNull('absent_entry_id')
            ->where(fn ($query) => $query->whereIn('home_entry_id', $entries)->orWhereIn('away_entry_id', $entries))
            ->doesntExist();
    }

    /**
     * Copies the team's list from its latest other tournament. Players who already play for
     * another team here are skipped, and it stops at the maximum.
     *
     * @return int number of players added
     */
    public function copyFromLastTournament(): int
    {
        $last = $this->lastEntry();

        if ($last === null) {
            throw new RegistrationException('Ova ekipa nema spisak s ranijeg turnira.');
        }

        $added = 0;

        $this->change(function () use ($last, &$added): void {
            $free = $this->max() - $this->entry->players()->count();

            foreach ($last->players()->with('player')->orderBy('id')->get() as $row) {
                $player = $row->player;

                if ($added >= $free || ! $player instanceof Player || $this->currentRow($player) !== null) {
                    continue;
                }

                $numberTaken = $row->shirt_number !== null
                    && $this->entry->players()->where('shirt_number', $row->shirt_number)->exists();

                $this->place($player, $numberTaken ? null : $row->shirt_number);
                $added++;
            }
        });

        return $added;
    }

    /** The team's registration at its last tournament with a list of players; a later one only if there is no other. */
    public function lastEntry(): ?TournamentTeam
    {
        return TournamentTeam::query()
            ->where('team_id', $this->entry->team_id)
            ->where('tournament_id', '!=', $this->tournament->id)
            ->whereHas('players')
            ->with('tournament')
            ->get()
            ->sortByDesc(fn (TournamentTeam $entry): array => [
                $entry->tournament?->starts_on->lte($this->tournament->starts_on) ?? false,
                $entry->tournament?->starts_on->toDateString(),
            ])
            ->first();
    }

    private function place(Player $player, ?int $shirtNumber): void
    {
        if ($this->entry->players()->count() >= $this->max()) {
            throw new RegistrationException("Na spisku je već {$this->max()} igrača, što je najviše dozvoljeno.");
        }

        $row = $this->currentRow($player);

        if ($row !== null) {
            $team = $row->registration?->nameHere();

            throw new RegistrationException("{$player->full_name} je već na spisku ekipe {$team}.");
        }

        $this->ensureNumberIsFree($shirtNumber);

        TournamentPlayer::create([
            'tournament_team_id' => $this->entry->id,
            'player_id' => $player->id,
            'shirt_number' => $shirtNumber,
        ]);
    }

    /** The player's place at this tournament, on whichever team. */
    private function currentRow(Player $player): ?TournamentPlayer
    {
        return TournamentPlayer::query()
            ->with('registration.team')
            ->where('tournament_id', $this->tournament->id)
            ->where('player_id', $player->id)
            ->first();
    }

    private function ensureNumberIsFree(?int $shirtNumber, ?int $exceptId = null): void
    {
        if ($shirtNumber === null) {
            return;
        }

        $taken = $this->entry->players()
            ->where('shirt_number', $shirtNumber)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw new RegistrationException("Broj {$shirtNumber} već ima drugi igrač ove ekipe.");
        }
    }

    /** Players beyond the free limit, in the order they were added, owe the fee. */
    private function updateFees(): void
    {
        $free = (int) $this->season->rule('free_players_limit');

        foreach ($this->entry->players()->orderBy('id')->get()->values() as $index => $row) {
            $extra = $index >= $free;

            if ($row->is_paid_extra !== $extra) {
                $row->update(['is_paid_extra' => $extra]);
            }

            if (! $extra) {
                $this->cancelFee($row->player_id);

                continue;
            }

            Charge::query()->firstOrCreate([
                'tournament_id' => $this->tournament->id,
                'team_id' => $this->entry->team_id,
                'player_id' => $row->player_id,
                'type' => ChargeType::ExtraPlayer,
            ], [
                'season_id' => $this->season->id,
                'amount' => (float) $this->season->rule('extra_player_fee'),
                'status' => ChargeStatus::Unpaid,
                'recorded_by' => $this->user->id,
            ]);
        }
    }

    /** A fee that was already paid stays on record. */
    private function cancelFee(int $playerId): void
    {
        Charge::query()
            ->where('tournament_id', $this->tournament->id)
            ->where('team_id', $this->entry->team_id)
            ->where('player_id', $playerId)
            ->where('type', ChargeType::ExtraPlayer)
            ->where('status', ChargeStatus::Unpaid)
            ->delete();
    }

    private function max(): int
    {
        return (int) $this->season->rule('max_players_per_tournament');
    }

    /** @param  callable(): void  $change */
    private function change(callable $change): void
    {
        DB::transaction(function () use ($change): void {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();

            if (! in_array($tournament->status, [TournamentStatus::Planned, TournamentStatus::InProgress], true)) {
                throw new RegistrationException('Turnir je predan i više se ne može mijenjati.');
            }

            $change();
            $this->updateFees();
        });
    }
}
