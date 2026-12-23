<?php

namespace App\Http\Controllers\Guest;

use App\Enums\TournamentStatus;
use App\Http\Controllers\Controller;
use App\League\GuestSearch;
use App\League\SeasonPage;
use App\League\TournamentPage;
use App\Models\Season;
use App\Models\Tournament;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public home page: the league table and the best scorers, what is played now and what comes next.
 *
 * @phpstan-import-type Summary from TournamentPage
 * @phpstan-import-type PublicMatch from TournamentPage
 * @phpstan-import-type TableRow from SeasonPage
 * @phpstan-import-type ScorerRow from SeasonPage
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $season = SeasonPage::current();

        // Closures: the page asks again only for the parts that change while a tournament is played.
        return Inertia::render('guest/home', [
            'season' => $season?->year,
            'live' => fn (): array => $season === null ? [] : $this->live($season),
            'upcoming' => fn (): array => $season === null ? [] : $this->upcoming($season),
            'last' => fn (): ?array => $season === null ? null : $this->last($season),
            'league' => fn (): array => $this->league($season),
            'search' => Inertia::optional(fn (): ?array => $season === null
                ? null
                : (new GuestSearch($season, $request->string('trazi')->limit(60, '')->toString()))->results()),
        ]);
    }

    /** @return array{season: int|null, table: list<TableRow>, scorers: list<ScorerRow>} */
    private function league(?Season $season): array
    {
        if ($season === null) {
            return ['season' => null, 'table' => [], 'scorers' => []];
        }

        $shown = SeasonPage::withTable($season);
        $page = new SeasonPage($shown);

        return ['season' => $shown->year, 'table' => $page->table(), 'scorers' => array_slice($page->scorers(), 0, 10)];
    }

    /** @return list<array{tournament: Summary, matches: list<PublicMatch>}> */
    private function live(Season $season): array
    {
        $live = [];

        foreach ($this->tournaments($season, TournamentStatus::InProgress) as $tournament) {
            $page = new TournamentPage($tournament);
            $live[] = ['tournament' => $page->summary(), 'matches' => $page->matches(withGoals: false)];
        }

        return $live;
    }

    /** @return list<array{tournament: Summary, teamIds: list<int>}> */
    private function upcoming(Season $season): array
    {
        $upcoming = [];

        foreach ($this->tournaments($season, TournamentStatus::Planned) as $tournament) {
            if ($tournament->ends_on->isBefore(today()) || count($upcoming) === 3) {
                continue;
            }

            $page = new TournamentPage($tournament);
            $upcoming[] = ['tournament' => $page->summary(), 'teamIds' => array_column($page->teams(), 'id')];
        }

        return $upcoming;
    }

    /** @return array{tournament: Summary, matches: list<PublicMatch>}|null the last finished tournament with its final */
    private function last(Season $season): ?array
    {
        $tournament = $this->tournaments($season, TournamentStatus::Submitted, TournamentStatus::Approved)->last();

        if ($tournament === null) {
            return null;
        }

        $page = new TournamentPage($tournament);
        $finals = array_filter($page->matches(withGoals: false), fn (array $match): bool => in_array($match['stage'], ['final', 'third_place'], true));

        return ['tournament' => $page->summary(), 'matches' => array_reverse(array_values($finals))];
    }

    /** @return Collection<int, Tournament> */
    private function tournaments(Season $season, TournamentStatus ...$statuses): Collection
    {
        return $season->tournaments()->whereIn('status', $statuses)->reorder('starts_on')->orderBy('ordinal')->get();
    }
}
