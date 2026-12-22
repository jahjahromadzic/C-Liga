<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\TournamentStatus;
use App\Http\Controllers\Controller;
use App\League\TournamentResult;
use App\League\TournamentSubmission;
use App\Models\Charge;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Last step of the tournament day: final order, best individuals, C-Duga, handing over.
 * Rules: docs/LEAGUE_RULES.md, section 15.
 *
 * @phpstan-type Option array{id: int, name: string, detail: string}
 */
class SubmissionController extends Controller
{
    public function show(Tournament $tournament): Response
    {
        Gate::authorize('openDelegatePanel', $tournament);

        $submission = new TournamentSubmission($tournament);
        $problem = $submission->problem();
        $players = $problem === null ? $this->players($tournament) : [];
        $leaders = $submission->leadingScorers();

        return Inertia::render('delegate/submission/index', [
            'tournament' => ['id' => $tournament->id, 'name' => $tournament->name],
            'canEnterData' => $problem === null
                && $tournament->status === TournamentStatus::InProgress
                && Gate::allows('enterData', $tournament),
            'problem' => $problem,
            'podium' => $problem === null ? $this->podium($tournament) : [],
            'thirdPlaceOpen' => $problem === null ? $this->thirdPlaceOpen($tournament) : [],
            'players' => $players,
            'teams' => $problem === null ? $this->teams($tournament) : [],
            'scorers' => [
                'goals' => $leaders['goals'],
                'players' => array_values(array_filter($players, fn (array $player): bool => in_array($player['id'], $leaders['playerIds'], true))),
            ],
            'awards' => [
                'top_scorer' => $submission->topScorerId(),
                'best_player' => $tournament->best_player_id,
                'best_goalkeeper' => $tournament->best_goalkeeper_id,
                'fair_play' => $tournament->fair_play_team_id,
            ],
            'charity' => $tournament->charity_amount === null ? null : (float) $tournament->charity_amount,
            'missing' => $submission->missing(),
            'unpaidRedCards' => Charge::query()
                ->where('tournament_id', $tournament->id)
                ->where('type', ChargeType::RedCard)
                ->where('status', ChargeStatus::Unpaid)
                ->count(),
        ]);
    }

    public function award(Request $request, Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'award' => ['required', Rule::in(TournamentSubmission::awards())],
            'id' => ['nullable', 'integer'],
        ]);

        (new TournamentSubmission($tournament))->choose($data['award'], isset($data['id']) ? (int) $data['id'] : null);

        return back();
    }

    public function charity(Request $request, Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['amount' => ['nullable', 'numeric', 'between:0,9999999']]);
        (new TournamentSubmission($tournament))->setCharity(isset($data['amount']) ? (float) $data['amount'] : null);

        return back();
    }

    public function submit(Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new TournamentSubmission($tournament))->submit();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turnir je predan adminu.']);

        return back();
    }

    /** @return list<string> first, second and (when it is known) third team */
    private function podium(Tournament $tournament): array
    {
        $known = $this->thirdPlaceOpen($tournament) === [] ? 3 : 2;
        $names = [];

        foreach ((new TournamentResult($tournament))->calculate() as $result) {
            if ($result->placement <= $known) {
                $names[] = $result->entry->displayName();
            }
        }

        return $names;
    }

    /** @return list<string> teams among which the admin chooses the third one (čl. 14.6) */
    private function thirdPlaceOpen(Tournament $tournament): array
    {
        $candidates = (new TournamentResult($tournament))->thirdPlaceCandidates();

        if (count($candidates) < 2) {
            return [];
        }

        $names = $tournament->registrations()->with('team')->whereKey($candidates)->get()
            ->map(fn (TournamentTeam $entry): string => $entry->displayName());

        return array_values($names->all());
    }

    /** @return list<Option> every player at the tournament, once */
    private function players(Tournament $tournament): array
    {
        $options = [];

        foreach ($tournament->rosterEntries()->with(['player', 'registration.team'])->get() as $row) {
            /** @var TournamentPlayer $row */
            $player = $row->player;

            if ($player instanceof Player) {
                $options[$player->id] = [
                    'id' => $player->id,
                    'name' => trim("{$player->last_name} {$player->first_name}"),
                    'detail' => (string) $row->registration?->team?->name,
                ];
            }
        }

        usort($options, fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return $options;
    }

    /** @return list<Option> */
    private function teams(Tournament $tournament): array
    {
        $options = $tournament->registrations()->with('team')->where('is_reentry', false)->get()
            ->map(fn (TournamentTeam $entry): array => ['id' => $entry->team_id, 'name' => (string) $entry->team?->name, 'detail' => ''])
            ->sortBy('name');

        return array_values($options->all());
    }
}
