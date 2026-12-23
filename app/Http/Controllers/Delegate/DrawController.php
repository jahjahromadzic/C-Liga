<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Http\Controllers\Controller;
use App\League\DrawException;
use App\League\DrawUndo;
use App\League\FinalsDraw;
use App\League\GroupDraw;
use App\League\GroupStage;
use App\League\GroupStandingRow;
use App\League\KnockoutDraw;
use App\League\ReentryRegistration;
use App\League\RoundNames;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The draw. The delegate decides how the tournament is played (knockout, or groups and then
 * knockout) when he makes the first draw; to change it, he takes that draw back.
 * Rules: docs/LEAGUE_RULES.md, sections 7, 9, 10 and 13.
 *
 * @phpstan-type Named array{id: int, name: string}
 * @phpstan-type GroupTable array{id: int, name: string, advance: int, rows: list<array{id: int, name: string, played: int, won: int, drawn: int, lost: int, goals: string, points: int, annulled: bool}>, tie: list<Named>, decided: bool}
 */
class DrawController extends Controller
{
    public function show(Tournament $tournament, #[CurrentUser] User $user): Response
    {
        Gate::authorize('openDelegatePanel', $tournament);

        return Inertia::render('delegate/draw/index', [
            'tournament' => ['id' => $tournament->id, 'name' => $tournament->name],
            'canEnterData' => Gate::allows('enterData', $tournament),
            'draw' => $this->nextDraw($tournament),
            'finals' => $tournament->isFinals() ? $this->finals($tournament) : null,
            'reentries' => $this->reentries(new ReentryRegistration($tournament, $user)),
            'groups' => $this->groups($tournament),
            'rounds' => $this->rounds($tournament),
            'undo' => Gate::allows('enterData', $tournament) ? (new DrawUndo($tournament))->available() : null,
        ]);
    }

    /** The first round of a knockout tournament, or the next round of any tournament. */
    public function knockout(Request $request, Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'mode' => ['required', Rule::in(['random', 'manual'])],
            'pairs' => ['array'],
            'pairs.*' => ['array', 'size:2'],
            'pairs.*.*' => ['integer'],
            'bye' => ['nullable', 'integer'],
            'third_place' => ['boolean'],
        ]);

        $this->ensureNotFinals($tournament);

        DB::transaction(function () use ($tournament, $data): void {
            $this->chooseFormat($tournament, TournamentFormat::Knockout);

            $draw = new KnockoutDraw($tournament);
            $thirdPlace = (bool) ($data['third_place'] ?? false);

            if ($data['mode'] === 'random') {
                $draw->drawRandom($thirdPlace);

                return;
            }

            $pairs = [];
            foreach ($data['pairs'] ?? [] as $pair) {
                $pairs[] = [(int) $pair[0], (int) $pair[1]];
            }

            $draw->drawManual($pairs, isset($data['bye']) ? (int) $data['bye'] : null, $thirdPlace);
        });

        return back();
    }

    public function groupStage(Request $request, Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate([
            'mode' => ['required', Rule::in(['random', 'manual'])],
            'advance' => ['required', 'integer', 'between:1,2'],
            'group_count' => ['required_if:mode,random', 'nullable', 'integer', 'between:2,26'],
            'groups' => ['required_if:mode,manual', 'nullable', 'array', 'between:2,26'],
            'groups.*' => ['array'],
            'groups.*.*' => ['integer'],
        ]);

        $this->ensureNotFinals($tournament);

        DB::transaction(function () use ($tournament, $data): void {
            $this->chooseFormat($tournament, TournamentFormat::GroupsKnockout);

            $draw = new GroupDraw($tournament);

            if ($data['mode'] === 'random') {
                $draw->drawRandom((int) $data['group_count'], (int) $data['advance']);

                return;
            }

            $groups = [];
            foreach (array_values($data['groups'] ?? []) as $index => $ids) {
                $groups["G{$index}"] = array_values(array_map(intval(...), $ids));
            }

            $draw->drawManual($groups, (int) $data['advance']);
        });

        return back();
    }

    /** First knockout round after the groups: 1A–2B, 1B–2A. */
    public function crosswise(Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new KnockoutDraw($tournament))->drawCrossGroups();

        return back();
    }

    /** Takes back the last draw, so it can be made again. */
    public function undo(Tournament $tournament): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        (new DrawUndo($tournament))->undo();

        return back();
    }

    /** Order of teams that are equal on every rule at the line for going through. */
    public function decideTie(Request $request, Tournament $tournament, TournamentGroup $group): RedirectResponse
    {
        Gate::authorize('enterData', $tournament);

        $data = $request->validate(['order' => ['required', 'array'], 'order.*' => ['integer']]);
        (new GroupStage($tournament))->decideTie($group, array_values(array_map(intval(...), $data['order'])));

        return back();
    }

    /** The system is chosen with the first draw; later calls keep what was chosen. */
    private function chooseFormat(Tournament $tournament, TournamentFormat $format): void
    {
        if (! $tournament->matches()->exists()) {
            $tournament->update(['format' => $format]);
        }
    }

    private function ensureNotFinals(Tournament $tournament): void
    {
        if ($tournament->isFinals()) {
            throw new DrawException('Finale nema žrijeba: parovi se prave iz tabele lige.');
        }
    }

    /**
     * What the delegate can draw now. "first": he also chooses the system; "next": the next
     * knockout round; "waiting": the message says what has to happen first; "done": final drawn.
     *
     * @return array{stage: string, message: string|null, title: string, teams: list<array{id: int, name: string, hadBye: bool}>, isFinal: bool, canAddThirdPlace: bool, canCross: bool}
     */
    private function nextDraw(Tournament $tournament): array
    {
        $state = ['stage' => 'waiting', 'message' => null, 'title' => 'Žrijeb', 'teams' => [], 'isFinal' => false, 'canAddThirdPlace' => false, 'canCross' => false];

        try {
            $this->ensureNotFinals($tournament);

            if (! $tournament->matches()->exists()) {
                return $this->firstDraw($tournament, $state);
            }

            $draw = new KnockoutDraw($tournament);
            $next = $draw->next();

            return [
                ...$state,
                'stage' => 'next',
                'title' => match (true) {
                    $next->isFinal() => 'Finale',
                    $next->reentries => 'Dodatne prijave, 1. krug',
                    default => (new RoundNames($tournament))->knockout($next->round, $next->entries->count()),
                },
                'teams' => $this->teams($tournament, $next->entries),
                'isFinal' => $next->isFinal(),
                'canAddThirdPlace' => $draw->canAddThirdPlaceMatch($next),
                'canCross' => $draw->canDrawCrosswise(),
            ];
        } catch (DrawException $e) {
            $done = $tournament->matches()->where('stage', MatchStage::Final)->exists();

            return [...$state, 'stage' => $done ? 'done' : 'waiting', 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  array{stage: string, message: string|null, title: string, teams: list<array{id: int, name: string, hadBye: bool}>, isFinal: bool, canAddThirdPlace: bool, canCross: bool}  $state
     * @return array{stage: string, message: string|null, title: string, teams: list<array{id: int, name: string, hadBye: bool}>, isFinal: bool, canAddThirdPlace: bool, canCross: bool}
     */
    private function firstDraw(Tournament $tournament, array $state): array
    {
        $entries = $tournament->registrations()
            ->where('status', RegistrationStatus::Registered)
            ->where('is_reentry', false)
            ->get();

        if ($entries->count() < 2) {
            throw new DrawException('Za žrijeb trebaju barem dvije ekipe. Prvo ih dodaj u dijelu Ekipe.');
        }

        return [...$state, 'stage' => 'first', 'teams' => $this->teams($tournament, $entries), 'isFinal' => $entries->count() === 2];
    }

    /**
     * @param  Collection<int, TournamentTeam>  $entries
     * @return list<array{id: int, name: string, hadBye: bool}>
     */
    private function teams(Tournament $tournament, Collection $entries): array
    {
        $names = $this->names($tournament);
        $byes = $tournament->matches()->where('result_type', MatchResultType::Bye)->pluck('home_entry_id')->all();

        $teams = [];
        foreach ($entries as $entry) {
            $teams[] = ['id' => $entry->id, 'name' => $names[$entry->id] ?? '', 'hadBye' => in_array($entry->id, $byes, true)];
        }

        usort($teams, fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return $teams;
    }

    /** @return list<GroupTable> */
    private function groups(Tournament $tournament): array
    {
        $stage = new GroupStage($tournament);
        $closed = $tournament->matches()->where('stage', '!=', MatchStage::Group)->exists();
        $tables = [];

        foreach ($tournament->groups()->get() as $group) {
            $rows = $stage->table($group);
            $tie = $closed ? [] : $stage->tie($group);

            $tables[] = [
                'id' => $group->id,
                'name' => $group->name,
                'advance' => $group->advance_count,
                'rows' => array_map(fn (GroupStandingRow $row): array => [
                    'id' => $row->entry->id,
                    'name' => $row->entry->displayName(),
                    'played' => $row->played,
                    'won' => $row->won,
                    'drawn' => $row->drawn,
                    'lost' => $row->lost,
                    'goals' => "{$row->goalsFor}:{$row->goalsAgainst}",
                    'points' => $row->points,
                    'annulled' => $row->annulled,
                ], $rows),
                'tie' => $this->named($tie),
                'decided' => $tie !== [] && $tie[0]->group_position !== null,
            ];
        }

        return $tables;
    }

    /** @return array{eligible: list<Named>, waiting: list<Named>} */
    private function reentries(ReentryRegistration $registration): array
    {
        return [
            'eligible' => $this->named($registration->eligible()->all()),
            'waiting' => $this->named($registration->waiting()->all()),
        ];
    }

    /** @return array{teams: list<array{id: int, name: string, seed: int}>, drawn: bool, next: string|null, message: string|null} */
    private function finals(Tournament $tournament): array
    {
        $finals = new FinalsDraw($tournament);
        $teams = [];
        foreach ($finals->seeded() as $entry) {
            $teams[] = ['id' => $entry->id, 'name' => $entry->displayName(), 'seed' => (int) $entry->seed];
        }

        $state = ['teams' => $teams, 'drawn' => $tournament->matches()->exists(), 'next' => null, 'message' => null];

        try {
            return [...$state, 'next' => $finals->nextRound()];
        } catch (DrawException $e) {
            return [...$state, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  array<int, TournamentTeam>  $entries
     * @return list<Named>
     */
    private function named(array $entries): array
    {
        return array_values(array_map(fn (TournamentTeam $entry): array => ['id' => $entry->id, 'name' => $entry->displayName()], $entries));
    }

    /** @return list<array{title: string, matches: list<array{home: string, away: string|null}>}> drawn knockout rounds, latest first */
    private function rounds(Tournament $tournament): array
    {
        $names = $this->names($tournament);
        $roundNames = new RoundNames($tournament);
        $rounds = [];

        foreach ($tournament->matches()->where('stage', '!=', MatchStage::Group)->get() as $match) {
            $title = match ($match->stage) {
                MatchStage::Final => 'Finale',
                MatchStage::ThirdPlace => 'Utakmica za 3. mjesto',
                default => $roundNames->of($match),
            };

            $rounds[$title] ??= ['title' => $title, 'matches' => []];
            $rounds[$title]['matches'][] = [
                'home' => $names[$match->home_entry_id] ?? '',
                'away' => $match->away_entry_id === null ? null : ($names[$match->away_entry_id] ?? ''),
            ];
        }

        return array_reverse(array_values($rounds));
    }

    /** @return array<int, string> entry id → name */
    private function names(Tournament $tournament): array
    {
        $names = [];
        foreach ($tournament->registrations()->with('team')->get() as $entry) {
            $names[$entry->id] = $entry->displayName();
        }

        return $names;
    }
}
