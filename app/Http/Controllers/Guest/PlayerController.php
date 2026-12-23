<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\League\PlayerPage;
use App\League\SeasonPage;
use App\Models\Player;
use Inertia\Inertia;
use Inertia\Response;

/** Public profile of one player. The delegate opens it too, to tell apart two players with the same name. */
class PlayerController extends Controller
{
    public function show(Player $player): Response
    {
        $page = new PlayerPage($player);
        $season = SeasonPage::current();

        return Inertia::render('guest/players/show', [
            'player' => ['id' => $player->id, 'name' => $player->full_name],
            'season' => $season?->year,
            'rank' => $page->rank($season),
            'totals' => $page->totals(),
            'teams' => $page->teams(),
            'tournaments' => $page->tournaments(),
        ]);
    }
}
