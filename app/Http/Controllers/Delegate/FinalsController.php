<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\League\DrawException;
use App\League\FinalsDraw;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** The Finale has no draw: teams and pairs come from the league table (docs/LEAGUE_RULES.md, section 7). */
class FinalsController extends Controller
{
    public function teams(Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new FinalsDraw($tournament))->register();

        return back();
    }

    /** The team gives up its place: everyone below moves up and the next one joins. */
    public function withdraw(Tournament $tournament, TournamentTeam $registration): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        if (! $tournament->isFinals()) {
            throw new DrawException('Ovo nije Finale sezone.');
        }

        if ($tournament->matches()->exists()) {
            throw new DrawException('Kostur Finala je već napravljen, ekipe se više ne mijenjaju.');
        }

        // Saved even when the league first has to decide who takes the place.
        $registration->update(['status' => RegistrationStatus::Withdrawn, 'seed' => null]);
        (new FinalsDraw($tournament))->register();

        return back();
    }

    public function pairs(Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new FinalsDraw($tournament))->drawNextRound();

        return back();
    }
}
