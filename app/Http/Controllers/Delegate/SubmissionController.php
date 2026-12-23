<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\TournamentStatus;
use App\Http\Controllers\Controller;
use App\League\TournamentCard;
use App\League\TournamentCardPdf;
use App\League\TournamentSubmission;
use App\Models\Charge;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Notifications\TournamentSubmitted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Last step of the tournament day: final order, best individuals, officials, C-Duga and
 * sending the Karton turnira (PDF) to the admin.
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
        $card = new TournamentCard($tournament);
        $problem = $submission->problem();
        $players = $problem === null ? $this->players($tournament) : [];
        $leaders = $submission->leadingScorers();

        return Inertia::render('delegate/submission/index', [
            'tournament' => ['id' => $tournament->id, 'name' => $tournament->name],
            'canEnterData' => $problem === null
                && $tournament->status === TournamentStatus::InProgress
                && Gate::allows('enterData', $tournament),
            'problem' => $problem,
            'podium' => $problem === null ? $card->podium() : [],
            'thirdPlaceOpen' => $problem === null ? $card->thirdPlaceOpen() : [],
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
            'details' => $tournament->only(TournamentSubmission::details()),
            'missing' => $submission->missing(),
            'emptyOptional' => $submission->emptyOptional(),
            'withoutFouls' => $submission->withoutFouls(),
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

    public function detail(Request $request, Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'name' => ['required', Rule::in(TournamentSubmission::details())],
            'value' => ['nullable', 'string', 'max:255'],
        ]);
        (new TournamentSubmission($tournament))->setDetail($data['name'], $data['value'] ?? null);

        return back();
    }

    public function submit(Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new TournamentSubmission($tournament))->submit();
        TournamentSubmitted::notifyAdmins($tournament);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Karton turnira je poslan adminu.']);

        return back();
    }

    /** Karton turnira (PDF): for the delegate of the tournament, before and after sending, and for admins. */
    public function card(Tournament $tournament): HttpResponse
    {
        Gate::authorize('openDelegatePanel', $tournament);
        abort_if((new TournamentSubmission($tournament))->problem() !== null, 404);

        return response(TournamentCardPdf::render($tournament), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.TournamentCardPdf::fileName($tournament).'"',
            'Cache-Control' => 'no-store, private',
        ]);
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
                    'detail' => (string) $row->registration?->nameHere(),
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
            ->map(fn (TournamentTeam $entry): array => ['id' => $entry->team_id, 'name' => $entry->nameHere(), 'detail' => ''])
            ->sortBy('name');

        return array_values($options->all());
    }
}
