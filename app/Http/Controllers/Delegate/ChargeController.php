<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\ChargeStatus;
use App\Http\Controllers\Controller;
use App\League\EntryFees;
use App\League\TournamentCharges;
use App\Models\Charge;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fines and payments of one tournament.
 * Rules: docs/LEAGUE_RULES.md, section 16.
 *
 * @phpstan-type EntryFeeRow array{id: int, team: string, reentry: bool, amount: float|null, paid: bool, note: string|null, canTakeBack: bool}
 * @phpstan-type ChargeRow array{id: int, type: string, who: string, team: string|null, from: string|null, amount: float, note: string|null, canTakeBack: bool}
 */
class ChargeController extends Controller
{
    private const array SHOWN = ['player', 'team', 'user', 'tournament', 'receiver'];

    public function index(Tournament $tournament, #[CurrentUser] User $user): Response
    {
        Gate::authorize('openDelegatePanel', $tournament);

        $charges = new TournamentCharges($tournament);
        $row = fn (Charge $charge): array => $this->row($charge, $tournament, $user);

        return Inertia::render('delegate/charges/index', [
            'tournament' => ['id' => $tournament->id, 'name' => $tournament->name],
            'canEnterData' => Gate::allows('enterData', $tournament),
            'unpaid' => $charges->unpaid()->with(self::SHOWN)->orderBy('id')->get()->map($row)->values()->all(),
            'settled' => $charges->settled()->with(self::SHOWN)->orderByDesc('paid_at')->orderByDesc('id')->get()->map($row)->values()->all(),
            // Forgiven fines are in the list, but no money came in.
            'collected' => (float) $charges->settled()->where('status', ChargeStatus::Paid)->sum('amount'),
            // The Finale has no entry fee.
            'entryFees' => $tournament->isFinals() ? null : $this->entryFees($tournament, $user),
        ]);
    }

    public function pay(Request $request, Tournament $tournament, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['charge_id' => ['required', 'integer']]);
        (new TournamentCharges($tournament))->pay((int) $data['charge_id'], $user);

        return back();
    }

    public function takeBack(Request $request, Tournament $tournament, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['charge_id' => ['required', 'integer']]);
        (new TournamentCharges($tournament))->takeBack((int) $data['charge_id'], $user);

        return back();
    }

    /** @return list<EntryFeeRow> */
    private function entryFees(Tournament $tournament, User $user): array
    {
        $fees = new EntryFees($tournament);

        return array_values($fees->entries()->map(fn (TournamentTeam $entry): array => [
            'id' => $entry->id,
            'team' => (string) $entry->team?->name,
            'reentry' => $entry->is_reentry,
            'amount' => $fees->amount($entry),
            'paid' => $entry->entry_fee_paid_at !== null,
            'note' => $this->received($entry->entry_fee_paid_at, $entry->entryFeeReceiver),
            'canTakeBack' => EntryFees::canTakeBack($entry, $user),
        ])->all());
    }

    /** @return ChargeRow */
    private function row(Charge $charge, Tournament $tournament, User $user): array
    {
        $player = trim("{$charge->player?->last_name} {$charge->player?->first_name}");
        $team = $charge->team?->name;

        return [
            'id' => $charge->id,
            'type' => $charge->type->getLabel(),
            'who' => $player !== '' ? $player : (string) ($team ?? $charge->user?->name),
            'team' => $player !== '' ? $team : null,
            // A debt from before: where it was made.
            'from' => $charge->tournament_id === $tournament->id ? null : ($charge->tournament->name ?? 'ranije'),
            'amount' => (float) $charge->amount,
            'note' => $this->note($charge),
            'canTakeBack' => TournamentCharges::canTakeBack($charge, $user),
        ];
    }

    private function note(Charge $charge): ?string
    {
        return $charge->status === ChargeStatus::Waived
            ? $charge->status->getLabel()
            : $this->received($charge->paid_at, $charge->receiver);
    }

    /** "Primio Emir Hodžić, 12. juni" */
    private function received(?CarbonImmutable $paidAt, ?User $receiver): ?string
    {
        if ($paidAt === null) {
            return null;
        }

        $day = $paidAt->isoFormat('D. MMMM');

        return $receiver === null ? "Plaćeno {$day}" : "Primio {$receiver->name}, {$day}";
    }
}
