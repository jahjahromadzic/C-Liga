<?php

namespace App\League;

use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Re-entry (dodatna prijava, dokup) — docs/LEAGUE_RULES.md, sections 1.5 and 9.
 *
 * At a knockout tournament a team that lost its first match may enter once more, under the same
 * name and with the same players, for round 1 only. It stays possible until round 2 is drawn.
 */
final class ReentryRegistration
{
    public function __construct(
        private readonly Tournament $tournament,
        private readonly User $user,
    ) {}

    /**
     * First registrations of teams that may enter again.
     *
     * @return Collection<int, TournamentTeam>
     */
    public function eligible(): Collection
    {
        $matches = $this->roundOne();

        if ($matches->isEmpty()) {
            return new Collection;
        }

        $losers = $matches
            ->filter(fn (GameMatch $match): bool => $match->status === MatchStatus::Finished && ! $match->isBye())
            ->map(fn (GameMatch $match): int => (int) ($match->winner_entry_id === $match->home_entry_id ? $match->away_entry_id : $match->home_entry_id))
            ->all();

        return $this->tournament->registrations()
            ->with('team')
            ->whereKey($losers)
            ->where('is_reentry', false)
            // Not a team that never came or was disqualified.
            ->where('status', RegistrationStatus::Registered)
            ->whereNotIn('team_id', $this->tournament->registrations()->where('is_reentry', true)->select('team_id'))
            ->get();
    }

    /**
     * Re-entries that have no match yet.
     *
     * @return Collection<int, TournamentTeam>
     */
    public function waiting(): Collection
    {
        $placed = $this->roundOne()
            ->flatMap(fn (GameMatch $match): array => [$match->home_entry_id, $match->away_entry_id])
            ->filter()
            ->all();

        return $this->tournament->registrations()
            ->with('team')
            ->where('is_reentry', true)
            ->whereNotIn('id', $placed)
            ->get();
    }

    public function add(TournamentTeam $entry): TournamentTeam
    {
        return $this->change(function () use ($entry): TournamentTeam {
            if (! $this->eligible()->contains('id', $entry->id)) {
                throw new RegistrationException('Ponovo se može prijaviti samo ekipa koja je izgubila prvu utakmicu, i to jednom, prije žrijeba 2. kruga.');
            }

            return TournamentTeam::create([
                'tournament_id' => $this->tournament->id,
                'team_id' => $entry->team_id,
                'sponsor' => $entry->sponsor,
                'is_reentry' => true,
                'reentry_of_id' => $entry->id,
                'status' => RegistrationStatus::Registered,
                'registered_by' => $this->user->id,
            ]);
        });
    }

    /** For a re-entry added by mistake, before it is drawn. */
    public function cancel(TournamentTeam $reentry): void
    {
        $this->change(function () use ($reentry): void {
            if (! $this->waiting()->contains('id', $reentry->id)) {
                throw new RegistrationException('Ova dodatna prijava je već izvučena.');
            }

            EntryFees::ensureNotPaid($reentry);
            $reentry->delete();
        });
    }

    /**
     * Matches of round 1, or nothing when a re-entry is not possible (any more).
     *
     * @return Collection<int, GameMatch>
     */
    private function roundOne(): Collection
    {
        if ($this->tournament->isFinals() || $this->tournament->format !== TournamentFormat::Knockout) {
            return new Collection;
        }

        $matches = $this->tournament->matches()->get();

        return $matches->contains(fn (GameMatch $match): bool => $match->round > 1 || $match->stage !== MatchStage::Knockout)
            ? new Collection
            : $matches;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function change(callable $change): mixed
    {
        return DB::transaction(function () use ($change): mixed {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();

            if ($tournament->status !== TournamentStatus::InProgress) {
                throw new RegistrationException('Dodatna prijava je moguća samo dok se turnir igra.');
            }

            return $change();
        });
    }
}
