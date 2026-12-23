<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\League\SeasonPage;
use App\League\TeamPage;
use App\Models\Team;
use Inertia\Inertia;
use Inertia\Response;

/** Public page of one team. */
class TeamController extends Controller
{
    public function show(Team $team): Response
    {
        $page = new TeamPage($team);

        return Inertia::render('guest/teams/show', [
            'team' => ['id' => $team->id, 'name' => $team->name, 'place' => $team->place],
            'standing' => $page->standing(SeasonPage::current()),
            'totals' => $page->totals(),
            'last' => $page->lastMatches(),
            'tournaments' => $page->tournaments(),
            'players' => $page->players(),
        ]);
    }
}
