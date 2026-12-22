<?php

namespace App\Http\Controllers\Delegate;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Http\Controllers\Controller;
use App\League\DrawException;
use App\League\GroupDraw;
use App\League\KnockoutDraw;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentTeam;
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
 * knockout) when he makes the first draw; after it the system cannot be changed.
 * Rules: docs/LEAGUE_RULES.md, sections 9, 10 and 13.
 */
class DrawController extends Controller
{
    public function show(Tournament $tournament): Response
    {
        Gate::authorize('openDelegatePanel', $tournament);

        return Inertia::render('delegate/draw/index', [
            'tournament' => ['id' => $tournament->id, 'name' => $tournament->name],
            'canEnterData' => Gate::allows('enterData', $tournament),
            'draw' => $this->nextDraw($tournament),
            'groups' => $this->groups($tournament),
            'rounds' => $this->rounds($tournament),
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
     * @return array{stage: string, message: string|null, title: string, teams: list<array{id: int, name: string, hadBye: bool}>, canAddThirdPlace: bool, canCross: bool}
     */
    private function nextDraw(Tournament $tournament): array
    {
        $state = ['stage' => 'waiting', 'message' => null, 'title' => 'Žrijeb', 'teams' => [], 'canAddThirdPlace' => false, 'canCross' => false];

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
                    default => "{$next->round}. krug",
                },
                'teams' => $this->teams($tournament, $next->entries),
                'canAddThirdPlace' => $draw->canAddThirdPlaceMatch($next),
                'canCross' => $draw->canDrawCrosswise(),
            ];
        } catch (DrawException $e) {
            $done = $tournament->matches()->where('stage', MatchStage::Final)->exists();

            return [...$state, 'stage' => $done ? 'done' : 'waiting', 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  array{stage: string, message: string|null, title: string, teams: list<array{id: int, name: string, hadBye: bool}>, canAddThirdPlace: bool, canCross: bool}  $state
     * @return array{stage: string, message: string|null, title: string, teams: list<array{id: int, name: string, hadBye: bool}>, canAddThirdPlace: bool, canCross: bool}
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

        return [...$state, 'stage' => 'first', 'teams' => $this->teams($tournament, $entries)];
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

    /** @return list<array{name: string, advance: int, teams: list<string>}> */
    private function groups(Tournament $tournament): array
    {
        $names = $this->names($tournament);

        $groups = $tournament->groups()->with('registrations')->get()
            ->map(fn (TournamentGroup $group): array => [
                'name' => $group->name,
                'advance' => $group->advance_count,
                'teams' => array_values($group->registrations->map(fn (TournamentTeam $entry): string => $names[$entry->id] ?? '')->all()),
            ]);

        return array_values($groups->all());
    }

    /** @return list<array{title: string, matches: list<array{home: string, away: string|null}>}> drawn knockout rounds, latest first */
    private function rounds(Tournament $tournament): array
    {
        $names = $this->names($tournament);
        $rounds = [];

        foreach ($tournament->matches()->where('stage', '!=', MatchStage::Group)->get() as $match) {
            $title = match ($match->stage) {
                MatchStage::Final => 'Finale',
                MatchStage::ThirdPlace => 'Utakmica za 3. mjesto',
                default => "{$match->round}. krug",
            };

            $rounds[$title] ??= ['title' => $title, 'matches' => []];
            $rounds[$title]['matches'][] = [
                'home' => $names[$match->home_entry_id] ?? '',
                'away' => $match->away_entry_id === null ? null : ($names[$match->away_entry_id] ?? ''),
            ];
        }

        return array_reverse(array_values($rounds));
    }

    /** @return array<int, string> entry id → name; a re-entry is marked with *, as in the league's tables */
    private function names(Tournament $tournament): array
    {
        $names = [];
        foreach ($tournament->registrations()->with('team')->get() as $entry) {
            $names[$entry->id] = $entry->team?->name.($entry->is_reentry ? ' *' : '');
        }

        return $names;
    }
}
