<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\CardType;
use App\Enums\MatchPublicStatus;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Http\Controllers\Controller;
use App\League\Discipline;
use App\League\MatchResult;
use App\League\MatchSchedule;
use App\League\MatchSheet;
use App\League\RoundNames;
use App\League\ScheduleRow;
use App\League\TournamentSubmission;
use App\Models\Card;
use App\Models\Charge;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Matches of the tournament day and (show) the scoreboard of one match.
 * Rules: docs/LEAGUE_RULES.md, sections 8 and 11.
 *
 * @phpstan-type MatchRow array{id: int, number: int, label: string, home: string, away: string, status: string, score: array{int, int}|null, penalties: array{int, int}|null, fouls: array{int|null, int|null}, winner: string|null, forfeit: bool, correcting: bool}
 * @phpstan-type SheetPlayer array{id: int, number: int|null, name: string, goals: int, yellow: bool, red: bool, out: string|null}
 * @phpstan-type Side array{entryId: int, rosterId: int, name: string, players: list<SheetPlayer>, ownGoals: int, unknownGoals: int, absencePenalty: bool}
 * @phpstan-type Fine array{id: int, type: string, player: string|null, team: string, amount: float}
 */
class MatchController extends Controller
{
    private const array FOULS = [
        'home_fouls' => ['nullable', 'integer', 'between:0,99'],
        'away_fouls' => ['nullable', 'integer', 'between:0,99'],
    ];

    public function index(Tournament $tournament): Response
    {
        return $this->page($tournament);
    }

    public function show(Tournament $tournament, GameMatch $match): Response
    {
        abort_if($match->isBye(), 404);

        return $this->page($tournament, $match);
    }

    public function start(Tournament $tournament, GameMatch $match, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        // When it cannot start, its page says why and what to do.
        if ($match->status !== MatchStatus::Scheduled || MatchSheet::startProblem($match) === null) {
            (new MatchSheet($match, $user))->start();
        }

        return redirect()->route('delegate.matches.show', [$tournament, $match]);
    }

    public function goal(Request $request, Tournament $tournament, GameMatch $match, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'entry_id' => ['required', 'integer'],
            'player_id' => ['nullable', 'integer'],
            'own_goal' => ['boolean'],
            'seen' => ['required', 'integer'],
        ]);

        (new MatchSheet($match, $user))->addGoal(
            (int) $data['entry_id'],
            isset($data['player_id']) ? (int) $data['player_id'] : null,
            (bool) ($data['own_goal'] ?? false),
            (int) $data['seen'],
        );

        return back();
    }

    public function card(Request $request, Tournament $tournament, GameMatch $match, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'entry_id' => ['required', 'integer'],
            'player_id' => ['required', 'integer'],
            'type' => ['required', Rule::enum(CardType::class)],
            'seen' => ['required', 'integer'],
        ]);

        (new MatchSheet($match, $user))->addCard((int) $data['entry_id'], (int) $data['player_id'], CardType::from($data['type']), (int) $data['seen']);

        return back();
    }

    public function undo(Request $request, Tournament $tournament, GameMatch $match, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['seen' => ['required', 'integer']]);
        (new MatchSheet($match, $user))->undo((int) $data['seen']);

        return back();
    }

    /** Takes out one goal or card, not only the last one. */
    public function remove(Request $request, Tournament $tournament, GameMatch $match, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'kind' => ['required', Rule::in(['goal', 'card'])],
            'id' => ['required', 'integer'],
        ]);
        (new MatchSheet($match, $user))->remove($data['kind'], (int) $data['id']);

        return back();
    }

    public function finish(Request $request, Tournament $tournament, GameMatch $match, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'home_penalties' => ['nullable', 'integer', 'between:0,99'],
            'away_penalties' => ['nullable', 'integer', 'between:0,99'],
            ...self::FOULS,
            'seen' => ['required', 'integer'],
        ]);

        (new MatchSheet($match, $user))->finish(
            isset($data['home_penalties']) ? (int) $data['home_penalties'] : null,
            isset($data['away_penalties']) ? (int) $data['away_penalties'] : null,
            (int) $data['seen'],
        );
        $this->saveFouls($match, $data);

        return $this->afterMatch($tournament);
    }

    /** Team fouls of a finished match: added later, or fixed. */
    public function fouls(Request $request, Tournament $tournament, GameMatch $match): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $this->saveFouls($match, $request->validate(self::FOULS));

        return back();
    }

    /** The match is not played: a team did not come, or it gives the match up. */
    public function notPlayed(Request $request, Tournament $tournament, GameMatch $match, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'reason' => ['required', Rule::in(['no_show', 'forfeit'])],
            // The team that did not come or gives up.
            'entry_id' => ['required', 'integer', Rule::in([$match->home_entry_id, $match->away_entry_id])],
        ]);

        $entryId = (int) $data['entry_id'];

        if ($data['reason'] === 'no_show') {
            (new MatchResult)->noShow($match, $entryId, $user);
        } else {
            (new MatchResult)->forfeit($match, (int) ($entryId === $match->home_entry_id ? $match->away_entry_id : $match->home_entry_id));
        }

        return $this->afterMatch($tournament);
    }

    /** Plays a match that has not started one place earlier or later. */
    public function move(Request $request, Tournament $tournament, GameMatch $match): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $schedule = new MatchSchedule($tournament);

        if ($data['direction'] === 'up') {
            $schedule->moveUp($match);
        } else {
            $schedule->moveDown($match);
        }

        return back();
    }

    /** The delegate confirms that a fine was paid. */
    public function payFine(Request $request, Tournament $tournament, GameMatch $match, #[CurrentUser] User $user): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['charge_id' => ['required', 'integer']]);
        (new MatchSheet($match, $user))->payFine((int) $data['charge_id']);

        return back();
    }

    /** Opens a finished match again, to fix the result. */
    public function reopen(Tournament $tournament, GameMatch $match): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new MatchResult)->reopen($match);

        return back();
    }

    /** @param  array<string, mixed>  $data */
    private function saveFouls(GameMatch $match, array $data): void
    {
        (new MatchResult)->setFouls(
            $match,
            isset($data['home_fouls']) ? (int) $data['home_fouls'] : null,
            isset($data['away_fouls']) ? (int) $data['away_fouls'] : null,
        );
    }

    /** After the last match (the final) come the awards and handing over. */
    private function afterMatch(Tournament $tournament): RedirectResponse
    {
        $next = (new TournamentSubmission($tournament))->problem() === null ? 'delegate.submission.show' : 'delegate.matches.index';

        return redirect()->route($next, $tournament);
    }

    private function page(Tournament $tournament, ?GameMatch $selected = null): Response
    {
        Gate::authorize('openDelegatePanel', $tournament);

        return Inertia::render('delegate/matches/index', [
            'tournament' => ['id' => $tournament->id, 'name' => $tournament->name],
            'canEnterData' => Gate::allows('enterData', $tournament),
            'matches' => $this->matches($tournament),
            'finalDrawn' => $tournament->matches()->where('stage', MatchStage::Final)->exists(),
            'hasGroups' => $tournament->groups()->exists(),
            'selected' => $selected === null ? null : $this->sheet($selected),
        ]);
    }

    /** @return list<MatchRow> */
    private function matches(Tournament $tournament): array
    {
        $groups = $tournament->groups()->pluck('name', 'id')->all();
        $rounds = new RoundNames($tournament);

        $rows = [];
        foreach ((new MatchSchedule($tournament))->rows() as $row) {
            $match = $row->match;
            $rows[] = $this->row($row, $match->stage === MatchStage::Group
                ? 'Grupa '.($groups[$match->group_id] ?? '').", {$match->round}. kolo"
                : $rounds->of($match));
        }

        return $rows;
    }

    /** @return MatchRow */
    private function row(ScheduleRow $row, string $label): array
    {
        $match = $row->match;
        $correcting = $match->isBeingCorrected();

        return [
            'id' => $match->id,
            'number' => $row->number,
            'label' => $label,
            'home' => (string) $match->homeEntry?->displayName(),
            'away' => (string) $match->awayEntry?->displayName(),
            'status' => $row->status->value,
            // The delegate also sees the score of the match on the pitch; guests do not.
            'score' => match (true) {
                $correcting, $row->status === MatchPublicStatus::OnPitch => MatchSheet::score($match),
                $row->status === MatchPublicStatus::Finished => [(int) $match->home_score, (int) $match->away_score],
                default => null,
            },
            'penalties' => $row->status === MatchPublicStatus::Finished && $match->wentToPenalties()
                ? [(int) $match->home_penalties, (int) $match->away_penalties]
                : null,
            'fouls' => [$match->home_fouls, $match->away_fouls],
            'winner' => match (true) {
                $correcting, $match->winner_entry_id === null => null,
                $match->winner_entry_id === $match->home_entry_id => 'home',
                default => 'away',
            },
            'forfeit' => $match->isForfeit() && ! $correcting,
            'correcting' => $correcting,
        ];
    }

    /** @return array{id: int, open: bool, correction: string|null, problem: string|null, fines: list<Fine>, absence: array{points: int, fine: float}, home: Side, away: Side, seen: int, last: string|null, entries: list<array{kind: string, id: int, text: string, team: string}>} */
    private function sheet(GameMatch $match): array
    {
        $home = $match->homeEntry()->with('team')->firstOrFail();
        $away = $match->awayEntry()->with('team')->firstOrFail();
        $last = MatchSheet::lastEntry($match);
        $season = $match->tournament()->firstOrFail()->season()->firstOrFail();

        return [
            'id' => $match->id,
            'open' => in_array($match->status, [MatchStatus::Scheduled, MatchStatus::InProgress], true),
            'correction' => (new MatchResult)->correctionRule($match),
            'problem' => $match->status === MatchStatus::Scheduled ? MatchSheet::startProblem($match) : null,
            'fines' => $this->fines($match),
            // What a team gets when it never came to the tournament (čl. 20.6).
            'absence' => ['points' => (int) $season->rule('no_show_points'), 'fine' => (float) $season->rule('no_show_fine')],
            'home' => $this->side($match, $home),
            'away' => $this->side($match, $away),
            'seen' => $last->entry_no ?? 0,
            'last' => $last === null ? null : $this->describe($last),
            'entries' => array_map(fn (Goal|Card $entry): array => [
                'kind' => $entry instanceof Card ? 'card' : 'goal',
                'id' => $entry->id,
                'text' => $this->describe($entry),
                'team' => (string) $entry->team?->name,
            ], MatchSheet::entries($match)),
        ];
    }

    /** @return list<Fine> */
    private function fines(GameMatch $match): array
    {
        $fines = (new Discipline($match))->fines()->map(fn (Charge $charge): array => [
            'id' => $charge->id,
            'type' => $charge->type->getLabel(),
            // null: the team owes it, for not coming.
            'player' => $charge->player === null ? null : trim("{$charge->player->last_name} {$charge->player->first_name}"),
            'team' => (string) $charge->team?->name,
            'amount' => (float) $charge->amount,
        ]);

        return array_values($fines->all());
    }

    /** @return Side */
    private function side(GameMatch $match, TournamentTeam $entry): array
    {
        $goals = $match->goals()->where('team_id', $entry->team_id)->get();
        $cards = $match->cards()->where('team_id', $entry->team_id)->get();
        $unavailable = (new Discipline($match))->unavailable($entry);
        $roster = $entry->roster()->with('player')->get();
        $lastNames = $roster->countBy(fn (TournamentPlayer $row): string => (string) $row->player?->last_name);

        $players = $roster
            ->sortBy(fn (TournamentPlayer $row): array => [$row->shirt_number ?? 100, (string) $row->player?->last_name])
            ->map(function (TournamentPlayer $row) use ($goals, $cards, $lastNames, $unavailable): array {
                $lastName = (string) $row->player?->last_name;
                $own = $cards->where('player_id', $row->player_id);
                $yellows = $own->where('type', CardType::Yellow)->count();

                return [
                    'id' => $row->player_id,
                    'number' => $row->shirt_number,
                    // Two players with the same last name: the first name tells them apart.
                    'name' => $lastNames->get($lastName) > 1 ? "{$lastName} {$row->player?->first_name}" : $lastName,
                    'goals' => $goals->where('player_id', $row->player_id)->count(),
                    'yellow' => $yellows > 0,
                    'red' => Discipline::sentOff($yellows, $own->where('type', CardType::Red)->count()),
                    // Why he may not play this match: third yellow, or an unpaid fine.
                    'out' => $unavailable[$row->player_id] ?? null,
                ];
            });

        return [
            'entryId' => $entry->id,
            // A re-entry plays with the list of its first registration.
            'rosterId' => $entry->roster_entry_id,
            'name' => $entry->displayName(),
            'players' => array_values($players->all()),
            'ownGoals' => $goals->where('is_own_goal', true)->count(),
            'unknownGoals' => $goals->where('is_own_goal', false)->whereNull('player_id')->count(),
            'absencePenalty' => (new MatchResult)->penalizesAbsence($match, $entry),
        ];
    }

    private function describe(Goal|Card $entry): string
    {
        $who = $entry->player->last_name ?? $entry->team?->name;

        return match (true) {
            $entry instanceof Card => "{$entry->type->getLabel()}, {$who}",
            $entry->is_own_goal => "Autogol za {$who}",
            default => "Gol, {$who}",
        };
    }
}
