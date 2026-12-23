<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\TournamentStatus;
use App\Http\Controllers\Controller;
use App\League\TournamentDay;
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
        $tournaments = $user->delegatedTournaments()->orderBy('starts_on')->orderBy('id')->get();

        // What is being played now; when nothing is, the first tournament that comes.
        $current = $tournaments->firstWhere('status', TournamentStatus::InProgress)
            ?? $tournaments->firstWhere('status', TournamentStatus::Planned);

        return Inertia::render('delegate/tournaments/index', [
            'current' => $current === null ? null : [
                ...$this->summary($current),
                'day' => (new TournamentDay($current))->summary(),
            ],
            'others' => $tournaments
                ->reject(fn (Tournament $tournament): bool => $tournament->id === $current?->id)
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
                'format' => $tournament->matches()->exists() ? $tournament->format->getLabel() : 'Bira se pri žrijebu',
                'organizer' => $tournament->organizer_name,
                'organizerPhone' => $tournament->organizer_phone,
                'day' => (new TournamentDay($tournament))->summary(),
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

    /** "11. juni 2027.", "11. – 13. juni 2027." or "30. juni – 2. juli 2027." */
    private function dates(Tournament $tournament): string
    {
        $first = $tournament->starts_on;
        $last = $tournament->ends_on;
        $end = $last->isoFormat('D. MMMM YYYY.');

        return match (true) {
            $first->isSameDay($last) => $end,
            $first->isSameMonth($last) => $first->isoFormat('D.').' – '.$end,
            default => $first->isoFormat('D. MMMM').' – '.$end,
        };
    }
}
