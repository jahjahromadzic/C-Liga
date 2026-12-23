<?php

namespace App\League;

use App\Enums\MatchPublicStatus;
use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What guests see of one tournament (docs/LEAGUE_RULES.md, section 8).
 *
 * Everything public goes through this class: never the score or the scorers of a match that is
 * not finished, never fines, debts or phone numbers.
 *
 * @phpstan-type Summary array{id: int, name: string, location: string, dates: string, status: string}
 * @phpstan-type Side array{teamId: int, name: string, goals: list<string>}
 * @phpstan-type PublicMatch array{id: int, stage: string, label: string, status: string, home: Side, away: Side, score: array{int, int}|null, penalties: array{int, int}|null, winner: string|null, forfeit: bool}
 * @phpstan-type Bye array{label: string, name: string}
 * @phpstan-type GroupTable array{name: string, advance: int, rows: list<array{teamId: int, name: string, played: int, won: int, drawn: int, lost: int, goals: string, points: int, annulled: bool}>}
 * @phpstan-type Scorer array{id: int, rank: int, name: string, team: string, goals: int}
 */
final class TournamentPage
{
    /** @var array<int, int>|null knockout round → number of teams in it */
    private ?array $roundSizes = null;

    public function __construct(private readonly Tournament $tournament) {}

    /** @return Summary */
    public function summary(): array
    {
        return [
            'id' => $this->tournament->id,
            'name' => $this->tournament->name,
            'location' => $this->tournament->location,
            'dates' => $this->dates(),
            'status' => match ($this->tournament->status) {
                TournamentStatus::Planned => 'planned',
                TournamentStatus::InProgress => 'live',
                TournamentStatus::Submitted, TournamentStatus::Approved => 'finished',
            },
        ];
    }

    /** @return list<PublicMatch> in playing order, byes left out */
    public function matches(bool $withGoals = true): array
    {
        $schedule = (new MatchSchedule($this->tournament))->rows();
        $groups = $this->tournament->groups()->pluck('name', 'id')->all();
        $goals = $withGoals ? $this->goalsByMatch($schedule) : [];
        $matches = [];

        foreach ($schedule as $row) {
            $match = $row->match;
            $finished = $row->showsScore();

            $matches[] = [
                'id' => $match->id,
                'stage' => $match->stage->value,
                'label' => $match->stage === MatchStage::Group
                    ? 'Grupa '.($groups[$match->group_id] ?? '')
                    : $this->roundLabel($match),
                'status' => $row->status->value,
                'home' => $this->side($match->homeEntry, $goals[$match->id] ?? []),
                'away' => $this->side($match->awayEntry, $goals[$match->id] ?? []),
                'score' => $finished ? [(int) $match->home_score, (int) $match->away_score] : null,
                'penalties' => $finished && $match->wentToPenalties()
                    ? [(int) $match->home_penalties, (int) $match->away_penalties]
                    : null,
                'winner' => match (true) {
                    ! $finished, $match->winner_entry_id === null => null,
                    $match->winner_entry_id === $match->home_entry_id => 'home',
                    default => 'away',
                },
                'forfeit' => $finished && $match->isForfeit(),
            ];
        }

        return $matches;
    }

    /** @return list<Bye> teams that went through a round without playing */
    public function byes(): array
    {
        $byes = [];
        foreach ($this->tournament->matches()->whereNull('away_entry_id')->with('homeEntry.team')->get() as $match) {
            $byes[] = ['label' => $this->roundLabel($match), 'name' => (string) $match->homeEntry?->displayName()];
        }

        return $byes;
    }

    /** @return list<GroupTable> */
    public function groups(): array
    {
        $stage = new GroupStage($this->tournament);
        $tables = [];

        foreach ($this->tournament->groups()->get() as $group) {
            $tables[] = [
                'name' => $group->name,
                'advance' => $group->advance_count,
                'rows' => array_map(fn (GroupStandingRow $row): array => [
                    'teamId' => $row->entry->team_id,
                    'name' => $row->entry->displayName(),
                    'played' => $row->played,
                    'won' => $row->won,
                    'drawn' => $row->drawn,
                    'lost' => $row->lost,
                    'goals' => "{$row->goalsFor}:{$row->goalsAgainst}",
                    'points' => $row->points,
                    'annulled' => $row->annulled,
                ], $stage->table($group)),
            ];
        }

        return $tables;
    }

    /** @return list<Scorer> most goals first; players with equal goals share the place */
    public function scorers(): array
    {
        $rows = [];

        $teams = $this->teamNames();

        foreach ($this->publicGoals($this->tournament->matches()->pluck('id')->all()) as $goal) {
            if ($goal->player === null) {
                continue;
            }

            $rows[$goal->player->id] ??= ['id' => $goal->player->id, 'rank' => 0, 'name' => $goal->player->full_name, 'team' => $teams[$goal->team_id] ?? '', 'goals' => 0];
            $rows[$goal->player->id]['goals']++;
        }

        usort($rows, fn (array $a, array $b): int => [$b['goals'], Str::ascii($a['name'])] <=> [$a['goals'], Str::ascii($b['name'])]);

        $scorers = [];
        foreach ($rows as $index => $row) {
            $previous = $scorers[$index - 1] ?? null;
            $row['rank'] = $previous !== null && $previous['goals'] === $row['goals'] ? $previous['rank'] : $index + 1;
            $scorers[] = $row;
        }

        return $scorers;
    }

    /** @return list<array{id: int, name: string, placement: int|null}> by placement once the league approved it, otherwise by name */
    public function teams(): array
    {
        $approved = $this->tournament->isApproved();
        $teams = [];

        $entries = $this->tournament->registrations()
            ->where('status', RegistrationStatus::Registered)
            ->where('is_reentry', false)
            ->with('team')
            ->get();

        foreach ($entries as $entry) {
            $teams[] = ['id' => $entry->team_id, 'name' => $entry->displayName(), 'placement' => $approved ? $entry->placement : null];
        }

        usort($teams, fn (array $a, array $b): int => [$a['placement'] ?? 999, Str::ascii($a['name'])] <=> [$b['placement'] ?? 999, Str::ascii($b['name'])]);

        return $teams;
    }

    /** @return list<array{label: string, value: string}> */
    public function info(): array
    {
        $tournament = $this->tournament;
        $drawn = $tournament->matches()->exists();

        return $this->filled([
            'Mjesto' => $tournament->location,
            'Datum' => $this->dates(),
            'Sistem' => $drawn ? $tournament->format->getLabel() : null,
            'Trajanje utakmice' => Tournament::MATCH_MINUTES[$tournament->match_minutes] ?? "{$tournament->match_minutes} minuta",
            'Organizator' => $tournament->organizer_name,
            'Nagradni fond' => $this->money($tournament->prize_fund),
            'Prva nagrada' => $this->money($tournament->first_prize),
            'Kotizacija' => $this->money($tournament->entry_fee),
        ]);
    }

    /** @return list<array{label: string, value: string}> best individuals, after the delegate handed the tournament over */
    public function awards(): array
    {
        $tournament = $this->tournament;

        if (! in_array($tournament->status, [TournamentStatus::Submitted, TournamentStatus::Approved], true)) {
            return [];
        }

        $players = Player::query()
            ->whereKey(array_filter([$tournament->top_scorer_id, $tournament->best_player_id, $tournament->best_goalkeeper_id]))
            ->get()
            ->keyBy('id');
        $name = fn (?int $id): ?string => $id === null ? null : $players->get($id)?->full_name;

        return $this->filled([
            'Najbolji strijelac' => $name($tournament->top_scorer_id),
            'Najbolji igrač' => $name($tournament->best_player_id),
            'Najbolji golman' => $name($tournament->best_goalkeeper_id),
            'Fer-plej ekipa' => $tournament->fair_play_team_id === null
                ? null
                : $this->teamNames()[$tournament->fair_play_team_id] ?? null,
        ]);
    }

    /** @return array<int, string> team id → the name it uses at this tournament */
    private function teamNames(): array
    {
        $names = [];
        foreach ($this->tournament->registrations()->with('team')->get() as $entry) {
            $names[$entry->team_id] = $entry->nameHere();
        }

        return $names;
    }

    /** "11. juni 2027.", "11. – 13. juni 2027." or "30. juli – 1. august 2027." */
    private function dates(): string
    {
        $from = $this->tournament->starts_on;
        $to = $this->tournament->ends_on;
        $last = $to->isoFormat('D. MMMM YYYY.');

        return match (true) {
            $from->isSameDay($to) => $last,
            $from->isSameMonth($to) => $from->isoFormat('D.').' – '.$last,
            default => $from->isoFormat('D. MMMM').' – '.$last,
        };
    }

    /** "Četvrtfinale" and "Polufinale" by the number of teams: the league draws every round again, so 24 → 12 → 6 → 3 is possible. */
    private function roundLabel(GameMatch $match): string
    {
        if ($match->stage === MatchStage::Final) {
            return 'Finale';
        }

        if ($match->stage === MatchStage::ThirdPlace) {
            return 'Za 3. mjesto';
        }

        if ($match->round === 1) {
            return $this->tournament->isFinals() ? 'Predkolo' : '1. krug';
        }

        return match ($this->roundSizes()[$match->round] ?? 0) {
            8 => 'Četvrtfinale',
            4 => 'Polufinale',
            default => "{$match->round}. krug",
        };
    }

    /** @return array<int, int> */
    private function roundSizes(): array
    {
        if ($this->roundSizes === null) {
            $this->roundSizes = [];

            foreach ($this->tournament->matches()->where('stage', MatchStage::Knockout)->get() as $match) {
                $this->roundSizes[$match->round] = ($this->roundSizes[$match->round] ?? 0) + ($match->away_entry_id === null ? 1 : 2);
            }
        }

        return $this->roundSizes;
    }

    /**
     * @param  list<Goal>  $goals
     * @return Side
     */
    private function side(?TournamentTeam $entry, array $goals): array
    {
        $scorers = [];
        foreach ($goals as $goal) {
            if ($goal->team_id !== $entry?->team_id) {
                continue;
            }

            $name = $goal->is_own_goal ? 'Autogol' : $goal->player?->full_name;

            if ($name !== null) {
                $scorers[$name] = ($scorers[$name] ?? 0) + 1;
            }
        }

        arsort($scorers);

        return [
            'teamId' => (int) $entry?->team_id,
            'name' => (string) $entry?->displayName(),
            'goals' => array_map(fn (string $name, int $count): string => $count > 1 ? "{$name} {$count}" : $name, array_keys($scorers), $scorers),
        ];
    }

    /**
     * @param  Collection<int, ScheduleRow>  $schedule
     * @return array<int, list<Goal>> match id → goals
     */
    private function goalsByMatch(Collection $schedule): array
    {
        $ids = [];
        foreach ($schedule as $row) {
            if ($row->status === MatchPublicStatus::Finished) {
                $ids[] = $row->match->id;
            }
        }

        $goals = [];
        foreach ($this->publicGoals($ids) as $goal) {
            $goals[$goal->match_id][] = $goal;
        }

        return $goals;
    }

    /**
     * Goals of finished matches; a forfeit has no scorers (čl. 5.13).
     *
     * @param  array<int, int>  $matchIds
     * @return Collection<int, Goal>
     */
    private function publicGoals(array $matchIds): Collection
    {
        return Goal::query()
            ->whereIn('match_id', $matchIds)
            ->whereHas('match', fn ($query) => $query
                ->where('status', MatchStatus::Finished)
                ->where('result_type', '!=', MatchResultType::Forfeit))
            ->with(['player', 'team'])
            ->orderBy('entry_no')
            ->get();
    }

    private function money(mixed $amount): ?string
    {
        $amount = is_numeric($amount) ? (float) $amount : 0.0;

        return $amount > 0 ? number_format($amount, 0, ',', '.').' KM' : null;
    }

    /**
     * @param  array<string, string|null>  $rows
     * @return list<array{label: string, value: string}>
     */
    private function filled(array $rows): array
    {
        $filled = [];
        foreach ($rows as $label => $value) {
            if ($value !== null && $value !== '') {
                $filled[] = ['label' => $label, 'value' => $value];
            }
        }

        return $filled;
    }
}
