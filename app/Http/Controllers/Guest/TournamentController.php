<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\League\SeasonPage;
use App\League\TournamentPage;
use App\Models\Tournament;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public pages of tournaments. What guests may see is decided in TournamentPage.
 */
class TournamentController extends Controller
{
    public function index(): Response
    {
        $season = SeasonPage::current();

        return Inertia::render('guest/tournaments/index', [
            'season' => $season?->year,
            'tournaments' => $season === null ? [] : (new SeasonPage($season))->tournaments(),
        ]);
    }

    public function show(Tournament $tournament): Response
    {
        $page = new TournamentPage($tournament);

        // Closures: while a tournament is played, the page asks again only for these parts.
        return Inertia::render('guest/tournaments/show', [
            'tournament' => fn (): array => $page->summary(),
            'matches' => fn (): array => $page->matches(),
            'byes' => fn (): array => $page->byes(),
            'groups' => fn (): array => $page->groups(),
            'scorers' => fn (): array => $page->scorers(),
            'teams' => fn (): array => $page->teams(),
            'awards' => fn (): array => $page->awards(),
            'info' => fn (): array => $page->info(),
        ]);
    }
}
