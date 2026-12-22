<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The delegate's tournaments ("Moji turniri") and the overview of one tournament.
 */
class TournamentController extends Controller
{
    public function index(#[CurrentUser] User $user): Response
    {
        return Inertia::render('delegate/tournaments/index', [
            'tournaments' => $user->delegatedTournaments()
                ->orderBy('starts_on')
                ->get()
                ->map(fn (Tournament $tournament): array => $this->summary($tournament))
                ->values()
                ->all(),
        ]);
    }

    public function show(Tournament $tournament): Response
    {
        Gate::authorize('openDelegatePanel', $tournament);

        return Inertia::render('delegate/tournaments/show', [
            'tournament' => [
                ...$this->summary($tournament),
                'format' => $tournament->format->getLabel(),
                'matchMinutes' => $tournament->match_minutes,
                'organizer' => $tournament->organizer_name,
                'organizerPhone' => $tournament->organizer_phone,
                'teamCount' => $tournament->registrations()
                    ->where('status', RegistrationStatus::Registered)
                    ->where('is_reentry', false)
                    ->count(),
            ],
            'canEnterData' => Gate::allows('enterData', $tournament),
        ]);
    }

    /** @return array{id: int, name: string, location: string, dates: string, status: string, statusLabel: string} */
    private function summary(Tournament $tournament): array
    {
        return [
            'id' => $tournament->id,
            'name' => $tournament->name,
            'location' => $tournament->location,
            'dates' => $this->dates($tournament),
            'status' => $tournament->status->value,
            'statusLabel' => $tournament->status->getLabel(),
        ];
    }

    /** "11. juni 2027.", or "11. juni – 13. juni 2027." for more days. */
    private function dates(Tournament $tournament): string
    {
        $last = $tournament->ends_on->isoFormat('D. MMMM YYYY.');

        return $tournament->starts_on->isSameDay($tournament->ends_on)
            ? $last
            : $tournament->starts_on->isoFormat('D. MMMM').' – '.$last;
    }
}
