<?php

namespace App\Http\Controllers\Delegate;

use App\Http\Controllers\Controller;
use App\League\KnownPlayers;
use App\League\Roster;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** The list of players of one team at one tournament. */
class PlayerController extends Controller
{
    /**
     * Either a known player (player_id) or a new one (first and last name). When somebody already
     * has that name, the delegate first says whether it is him or another person.
     */
    public function store(Request $request, Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'player_id' => ['nullable', 'integer', 'exists:players,id'],
            'first_name' => ['required_without:player_id', 'nullable', 'string', 'max:255'],
            'last_name' => ['required_without:player_id', 'nullable', 'string', 'max:255'],
            'another_person' => ['boolean'],
        ], [
            'first_name.required_without' => 'Upiši ime.',
            'last_name.required_without' => 'Upiši prezime.',
        ]);

        $roster = new Roster($registration, $user);

        if (isset($data['player_id'])) {
            $roster->add(Player::query()->whereKey($data['player_id'])->firstOrFail());

            return back();
        }

        $firstName = Str::squish((string) $data['first_name']);
        $lastName = Str::squish((string) $data['last_name']);

        if (! ($data['another_person'] ?? false)) {
            $known = KnownPlayers::sameName($firstName, $lastName);

            if ($known->isNotEmpty()) {
                return back()
                    ->withErrors(['same_name' => 'Igrač s ovim imenom već postoji.'])
                    ->with('same_name', $known->modelKeys());
            }
        }

        $roster->addNew($firstName, $lastName);

        return back();
    }

    public function update(Request $request, Tournament $tournament, TournamentTeam $registration, TournamentPlayer $player, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['number' => ['nullable', 'integer', 'between:0,99']], attributes: ['number' => 'broj dresa']);
        (new Roster($registration, $user))->setShirtNumber($player, isset($data['number']) ? (int) $data['number'] : null);

        return back();
    }

    public function destroy(Tournament $tournament, TournamentTeam $registration, TournamentPlayer $player, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new Roster($registration, $user))->remove($player);

        return back();
    }

    public function copy(Tournament $tournament, TournamentTeam $registration, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $added = (new Roster($registration, $user))->copyFromLastTournament();
        Inertia::flash('toast', ['type' => 'success', 'message' => "Preuzeto igrača: {$added}. Provjeri spisak."]);

        return back();
    }
}
