<?php

namespace App\League;

use App\Enums\RegistrationStatus;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which teams paid the entry fee (kotizacija) — docs/LEAGUE_RULES.md, section 16.
 *
 * Kept apart from fines: an unpaid entry fee does not stop a team from playing. A re-entry pays
 * its own fee (dokup). The amounts are those of the tournament, set by the admin.
 */
final readonly class EntryFees
{
    public function __construct(private Tournament $tournament) {}

    /**
     * Teams that play, and those that left after they had paid; by name.
     *
     * @return Collection<int, TournamentTeam>
     */
    public function entries(): Collection
    {
        return $this->tournament->registrations()
            ->with(['team', 'entryFeeReceiver'])
            ->where(fn ($query) => $query
                ->where('status', RegistrationStatus::Registered)
                ->orWhereNotNull('entry_fee_paid_at'))
            ->get()
            ->sortBy(fn (TournamentTeam $entry): string => mb_strtolower($entry->displayName()))
            ->values();
    }

    /** What was paid, null when nobody had entered the price by then; before the payment the price. */
    public function amount(TournamentTeam $entry): ?float
    {
        if ($entry->entry_fee_paid_at === null) {
            return $this->price($entry);
        }

        return $entry->entry_fee_paid_amount === null ? null : (float) $entry->entry_fee_paid_amount;
    }

    private function price(TournamentTeam $entry): ?float
    {
        $price = $entry->is_reentry ? $this->tournament->reentry_fee : $this->tournament->entry_fee;

        return $price === null ? null : (float) $price;
    }

    public function pay(TournamentTeam $entry, User $user): void
    {
        DB::transaction(function () use ($entry, $user): void {
            $entry = $this->lock($entry);

            if ($entry->entry_fee_paid_at !== null) {
                throw new ChargeException("{$entry->displayName()}: kotizacija je već plaćena.");
            }

            $entry->update([
                'entry_fee_paid_at' => now(),
                'entry_fee_received_by' => $user->id,
                'entry_fee_paid_amount' => $this->price($entry),
            ]);
        });
    }

    /** Marked by mistake. Only the one who recorded the payment, or an admin, takes it back. */
    public function takeBack(TournamentTeam $entry, User $user): void
    {
        DB::transaction(function () use ($entry, $user): void {
            $entry = $this->lock($entry);

            if (! self::canTakeBack($entry, $user)) {
                throw new ChargeException('Ovu uplatu nisi ti upisao, pa je može vratiti samo admin.');
            }

            $entry->update(['entry_fee_paid_at' => null, 'entry_fee_received_by' => null, 'entry_fee_paid_amount' => null]);
        });
    }

    public static function canTakeBack(TournamentTeam $entry, User $user): bool
    {
        return $entry->entry_fee_paid_at !== null && ($entry->entry_fee_received_by === $user->id || $user->isAdmin());
    }

    /** A registration cannot disappear together with the money that was paid for it. */
    public static function ensureNotPaid(TournamentTeam $entry): void
    {
        if ($entry->entry_fee_paid_at !== null) {
            throw new RegistrationException('Ekipa je platila kotizaciju. Prvo u dijelu Uplate označi da nije plaćena.');
        }
    }

    private function lock(TournamentTeam $entry): TournamentTeam
    {
        return $this->tournament->registrations()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
    }
}
