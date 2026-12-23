<?php

namespace App\League;

use App\Enums\ChargeStatus;
use App\Models\Charge;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Fines and fees the delegate collects at one tournament — docs/LEAGUE_RULES.md, section 16.
 *
 * Besides those made at this tournament, also what its teams and players still owe from before:
 * a team with an unpaid red card cannot play (čl. 10.16), so the delegate has to see it.
 */
final readonly class TournamentCharges
{
    public function __construct(private Tournament $tournament) {}

    /** @return Builder<Charge> */
    public function unpaid(): Builder
    {
        return Charge::query()
            ->where('status', ChargeStatus::Unpaid)
            ->where(fn (Builder $query) => $query
                ->where('tournament_id', $this->tournament->id)
                ->orWhere(fn (Builder $query) => $this->ofTeamsHere($query)));
    }

    /**
     * Paid fines of this tournament, and older ones that were paid while it was played.
     *
     * @return Builder<Charge>
     */
    public function settled(): Builder
    {
        return Charge::query()
            ->where('status', '!=', ChargeStatus::Unpaid)
            ->where(fn (Builder $query) => $query
                ->where('tournament_id', $this->tournament->id)
                ->orWhere(fn (Builder $query) => $this->ofTeamsHere($query)
                    ->whereDate('paid_at', '>=', $this->tournament->starts_on)
                    ->whereDate('paid_at', '<=', $this->tournament->ends_on)));
    }

    public function pay(int $chargeId, User $user): void
    {
        DB::transaction(function () use ($chargeId, $user): void {
            $charge = $this->unpaid()->whereKey($chargeId)->lockForUpdate()->first()
                ?? throw new ChargeException('Ovo je već plaćeno.');

            $charge->update(['status' => ChargeStatus::Paid, 'paid_at' => now(), 'received_by' => $user->id]);
        });
    }

    /** "Plaćeno" was pressed by mistake. Only the one who recorded the payment, or an admin, takes it back. */
    public function takeBack(int $chargeId, User $user): void
    {
        DB::transaction(function () use ($chargeId, $user): void {
            $charge = $this->settled()->whereKey($chargeId)->lockForUpdate()->first();

            if ($charge === null || ! self::canTakeBack($charge, $user)) {
                throw new ChargeException('Ovu uplatu nisi ti upisao, pa je može vratiti samo admin.');
            }

            $charge->update(['status' => ChargeStatus::Unpaid, 'paid_at' => null, 'received_by' => null]);
        });
    }

    public static function canTakeBack(Charge $charge, User $user): bool
    {
        return $charge->status === ChargeStatus::Paid && ($charge->received_by === $user->id || $user->isAdmin());
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    private function ofTeamsHere(Builder $query): Builder
    {
        $teams = TournamentTeam::query()->where('tournament_id', $this->tournament->id)->select('team_id');
        $players = TournamentPlayer::query()->where('tournament_id', $this->tournament->id)->select('player_id');

        return $query->where(fn (Builder $query) => $query->whereIn('team_id', $teams)->orWhereIn('player_id', $players));
    }
}
