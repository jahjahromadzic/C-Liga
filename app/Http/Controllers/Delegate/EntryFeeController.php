<?php

namespace App\Http\Controllers\Delegate;

use App\Http\Controllers\Controller;
use App\League\EntryFees;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Marks which teams paid the entry fee; the list is a part of the payments page (ChargeController).
 * Rules: docs/LEAGUE_RULES.md, section 16.
 */
class EntryFeeController extends Controller
{
    public function pay(Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new EntryFees($tournament))->pay($registration, $user);

        return back();
    }

    public function takeBack(Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new EntryFees($tournament))->takeBack($registration, $user);

        return back();
    }
}
