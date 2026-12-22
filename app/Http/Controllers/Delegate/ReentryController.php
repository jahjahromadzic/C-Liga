<?php

namespace App\Http\Controllers\Delegate;

use App\Http\Controllers\Controller;
use App\League\ReentryRegistration;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** Re-entry of a team that lost its first match (dokup), on the draw page. */
class ReentryController extends Controller
{
    /** $registration: the team's first registration. */
    public function store(Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new ReentryRegistration($tournament, $user))->add($registration);

        return back();
    }

    /** $registration: the re-entry itself. */
    public function destroy(Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new ReentryRegistration($tournament, $user))->cancel($registration);

        return back();
    }
}
