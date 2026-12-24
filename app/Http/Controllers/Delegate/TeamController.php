<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\League\KnownPlayers;
use App\League\Roster;
use App\League\TeamName;
use App\League\TeamRegistration;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Teams of one tournament and (show) the players of the chosen team.
 * One page for both: side by side on a laptop, one after the other on a phone.
 *
 * @phpstan-type KnownPlayer array{id: int, name: string, teams: list<string>, takenBy: string|null}
 */
class TeamController extends Controller
{
    private const int MAX_MATCHES = 8;

    public function index(Request $request, Tournament $tournament, #[CurrentUser] User $user): Response
    {
        return $this->page($request, $tournament, $user);
    }

    public function show(Request $request, Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): Response
    {
        return $this->page($request, $tournament, $user, $registration);
    }

    public function store(Request $request, Tournament $tournament, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // His answer when the name looks like a team the league already has.
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'another_team' => ['boolean'],
        ], attributes: ['name' => 'naziv ekipe']);

        $name = new TeamName($data['name']);
        $team = isset($data['team_id']) ? Team::query()->whereKey($data['team_id'])->firstOrFail() : null;
        $another = (bool) ($data['another_team'] ?? false);

        if ($team === null && ! $another && $name->known() === null) {
            $similar = $name->similar();

            if ($similar !== []) {
                return back()
                    ->withErrors(['similar' => 'Slična ekipa već postoji.'])
                    ->with('similar_teams', array_map(fn (Team $team): int => $team->id, $similar));
            }
        }

        $entry = (new TeamRegistration($tournament, $user))->register($name->full, $team, $another);

        return redirect()->route('delegate.teams.show', [$tournament, $entry]);
    }

    /** The sponsor in the name of the team, only at this tournament. */
    public function update(Request $request, Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['sponsor' => ['nullable', 'string', 'max:150']], attributes: ['sponsor' => 'sponzor']);
        (new TeamRegistration($tournament, $user))->setSponsor($registration, $data['sponsor'] ?? null);

        return back();
    }

    public function destroy(Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new TeamRegistration($tournament, $user))->remove($registration);

        return redirect()->route('delegate.teams.index', $tournament);
    }

    private function page(Request $request, Tournament $tournament, User $user, ?TournamentTeam $selected = null): Response
    {
        Gate::authorize('openDelegatePanel', $tournament);

        $season = $tournament->season()->firstOrFail();
        $search = Str::squish($request->string('q')->value());

        return Inertia::render('delegate/teams/index', [
            'tournament' => ['id' => $tournament->id, 'name' => $tournament->name],
            'canEnterData' => Gate::allows('enterData', $tournament),
            'drawn' => $tournament->matches()->exists(),
            // The teams of the Finale come from the league table, on the draw page.
            'finals' => $tournament->isFinals(),
            'teams' => $this->teams($tournament),
            'selected' => $selected === null ? null : $this->roster($selected, $user),
            'limits' => $this->limits($season),
            'teamMatches' => fn (): array => $selected === null ? $this->findTeams($tournament, $search) : [],
            'playerMatches' => fn (): array => $selected === null ? [] : $this->findPlayers($tournament, $search),
            // After a new team was typed whose name looks like one the league already has.
            'similarTeams' => $this->similarTeams($tournament, (array) $request->session()->get('similar_teams', [])),
            // After a new player was typed whose name somebody already has.
            'sameName' => $this->players($tournament, Player::query()->whereKey((array) $request->session()->get('same_name', []))->orderBy('id')->get()),
        ]);
    }

    /** @return list<array{id: int, name: string, playerCount: int}> */
    private function teams(Tournament $tournament): array
    {
        $entries = $tournament->registrations()
            ->with('team')
            ->withCount('players')
            ->where('status', RegistrationStatus::Registered)
            ->where('is_reentry', false)
            ->get()
            ->sortBy(fn (TournamentTeam $entry): string => Str::lower($entry->nameHere()))
            ->map(fn (TournamentTeam $entry): array => [
                'id' => $entry->id,
                'name' => $entry->nameHere(),
                'playerCount' => (int) $entry->getAttribute('players_count'),
            ]);

        return array_values($entries->all());
    }

    /** @return array{id: int, name: string, leagueName: string, sponsor: string|null, lastSponsor: string|null, canCopy: bool, canRemovePlayers: bool, players: list<array{id: int, number: int|null, name: string, extra: bool}>} */
    private function roster(TournamentTeam $entry, User $user): array
    {
        $players = $entry->players()->with('player')->orderBy('id')->get()
            ->map(fn (TournamentPlayer $row): array => [
                'id' => $row->id,
                'number' => $row->shirt_number,
                'name' => $this->listName($row->player),
                'extra' => (bool) $row->is_paid_extra,
            ]);

        return [
            'id' => $entry->id,
            'name' => $entry->nameHere(),
            'leagueName' => (string) $entry->team?->name,
            'sponsor' => $entry->sponsor,
            'lastSponsor' => $this->lastSponsor($entry),
            'canRemovePlayers' => (new Roster($entry, $user))->canRemovePlayers(),
            'canCopy' => $players->isEmpty() && (new Roster($entry, $user))->lastEntry() !== null,
            'players' => array_values($players->all()),
        ];
    }

    /** What the team had in its name the last time it had a sponsor. */
    private function lastSponsor(TournamentTeam $entry): ?string
    {
        return TournamentTeam::query()
            ->where('team_id', $entry->team_id)
            ->where('tournament_id', '!=', $entry->tournament_id)
            ->whereNotNull('sponsor')
            ->latest('id')
            ->first()
            ?->sponsor;
    }

    /** @return array{max: int, fee: int} */
    private function limits(Season $season): array
    {
        return [
            'max' => (int) $season->rule('max_players_per_tournament'),
            'fee' => (int) $season->rule('extra_player_fee'),
        ];
    }

    /** @return list<string> names of known teams that are not at this tournament yet */
    private function findTeams(Tournament $tournament, string $search): array
    {
        if (Str::length($search) < 2) {
            return [];
        }

        $names = Team::query()
            ->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
            ->whereNotIn('id', $tournament->registrations()->select('team_id'))
            ->orderBy('name')
            ->limit(self::MAX_MATCHES)
            ->get()
            ->map(fn (Team $team): string => $team->name);

        return array_values($names->all());
    }

    /**
     * @param  array<mixed>  $ids
     * @return list<array{id: int, name: string, here: bool}>
     */
    private function similarTeams(Tournament $tournament, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $here = $tournament->registrations()->pluck('team_id')->all();
        $teams = Team::query()->whereKey($ids)->orderBy('name')->get()
            ->map(fn (Team $team): array => ['id' => $team->id, 'name' => $team->name, 'here' => in_array($team->id, $here, true)]);

        return array_values($teams->all());
    }

    /** @return list<KnownPlayer> */
    private function findPlayers(Tournament $tournament, string $search): array
    {
        if (Str::length($search) < 2) {
            return [];
        }

        $query = Player::query();

        // Every typed word must start the first or the last name, in any order.
        foreach (explode(' ', $search) as $word) {
            $like = addcslashes($word, '%_\\').'%';
            $query->where(fn ($q) => $q->whereLike('last_name', $like)->orWhereLike('first_name', $like));
        }

        return $this->players($tournament, $query->orderBy('last_name')->orderBy('first_name')->limit(self::MAX_MATCHES)->get());
    }

    /**
     * @param  Collection<int, Player>  $players
     * @return list<KnownPlayer>
     */
    private function players(Tournament $tournament, Collection $players): array
    {
        $known = [];
        foreach ($players->load('rosterEntries.registration.team') as $player) {
            $known[] = KnownPlayers::describe($player, $tournament);
        }

        return $known;
    }

    /** "Begić Amar": last name first, as on the league's lists. */
    private function listName(?Player $player): string
    {
        return trim("{$player?->last_name} {$player?->first_name}");
    }
}
