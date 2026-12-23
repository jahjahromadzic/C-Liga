<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\League\SeasonPage;
use App\Models\Season;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public league pages of one season: table, scorers and teams. An earlier season: ?sezona=2026.
 */
class LeagueController extends Controller
{
    public function table(Request $request): Response
    {
        $season = $this->season($request);

        return Inertia::render('guest/table', [
            ...$this->seasons($season),
            'rows' => $season === null ? [] : (new SeasonPage($season))->table(),
        ]);
    }

    public function scorers(Request $request): Response
    {
        $season = $this->season($request);

        return Inertia::render('guest/scorers', [
            ...$this->seasons($season),
            'rows' => $season === null ? [] : (new SeasonPage($season))->scorers(),
        ]);
    }

    public function teams(Request $request): Response
    {
        $season = $this->season($request);

        return Inertia::render('guest/teams', [
            ...$this->seasons($season),
            'rows' => $season === null ? [] : (new SeasonPage($season))->teams(),
        ]);
    }

    private function season(Request $request): ?Season
    {
        if (! $request->filled('sezona')) {
            return SeasonPage::current();
        }

        $year = $request->integer('sezona');
        abort_unless(in_array($year, SeasonPage::years(), true), 404);

        return Season::query()->where('year', $year)->firstOrFail();
    }

    /** @return array{season: int|null, years: list<int>} */
    private function seasons(?Season $season): array
    {
        return ['season' => $season?->year, 'years' => SeasonPage::years()];
    }
}
