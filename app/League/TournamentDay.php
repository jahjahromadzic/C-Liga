<?php

namespace App\League;

use App\Enums\MatchPublicStatus;
use App\Enums\RegistrationStatus;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;

/**
 * How far the tournament day has come and the one thing the delegate does next, for the first
 * screen of his panel. Only reads; every rule stays in the classes that make the change.
 *
 * @phpstan-type Step array{kind: 'teams'|'draw'|'start'|'match'|'submission', label: string, title: string, pair: array{string, string}|null, action: string, matchId: int|null}
 * @phpstan-type Row array{id: int, home: string, away: string, status: string, score: array{int, int}|null, penalties: array{int, int}|null}
 */
final readonly class TournamentDay
{
    /** On the first screen: this many matches before and after the one that is played now. */
    private const int BEFORE = 3;

    private const int AFTER = 4;

    public function __construct(private Tournament $tournament) {}

    /** @return array{teams: int, matches: int, played: int, unpaid: int, entryFees: array{paid: int, of: int}|null, step: Step, schedule: list<Row>, entered: list<array{id: int, name: string, players: int}>} */
    public function summary(): array
    {
        $rows = (new MatchSchedule($this->tournament))->rows()
            ->reject(fn (ScheduleRow $row): bool => $row->status === MatchPublicStatus::Cancelled)
            ->values();
        $entries = $this->tournament->isFinals() ? null : (new EntryFees($this->tournament))->entries();

        return [
            'teams' => $this->teamCount(),
            'matches' => $rows->count(),
            'played' => $rows->where('status', MatchPublicStatus::Finished)->count(),
            'unpaid' => (new TournamentCharges($this->tournament))->unpaid()->count(),
            // The Finale has no entry fee.
            'entryFees' => $entries === null ? null : [
                'paid' => $entries->whereNotNull('entry_fee_paid_at')->count(),
                'of' => $entries->count(),
            ],
            'step' => $this->step($rows),
            'schedule' => $this->schedule($rows),
            // Until the draw there are no matches to show, only the teams.
            'entered' => $rows->isEmpty() ? $this->entered() : [],
        ];
    }

    /**
     * Matches around the one that is played now; the last ones when all are finished.
     *
     * @param  Collection<int, ScheduleRow>  $rows
     * @return list<Row>
     */
    private function schedule(Collection $rows): array
    {
        $now = $rows->search(fn (ScheduleRow $row): bool => $row->status !== MatchPublicStatus::Finished);
        $from = max(0, ($now === false ? $rows->count() - self::AFTER : $now) - self::BEFORE);

        return array_values($rows->slice($from, self::BEFORE + 1 + self::AFTER)->map(fn (ScheduleRow $row): array => [
            'id' => $row->match->id,
            'home' => (string) $row->match->homeEntry?->displayName(),
            'away' => (string) $row->match->awayEntry?->displayName(),
            'status' => $row->status->value,
            'score' => $row->showsScore() ? [(int) $row->match->home_score, (int) $row->match->away_score] : null,
            'penalties' => $row->showsScore() && $row->match->wentToPenalties()
                ? [(int) $row->match->home_penalties, (int) $row->match->away_penalties]
                : null,
        ])->all());
    }

    /** @return list<array{id: int, name: string, players: int}> */
    private function entered(): array
    {
        $entries = $this->tournament->registrations()
            ->with('team')
            ->withCount('players')
            ->where('status', RegistrationStatus::Registered)
            ->get()
            ->sortBy(fn (TournamentTeam $entry): string => mb_strtolower($entry->displayName()));

        return array_values($entries->map(fn (TournamentTeam $entry): array => [
            'id' => $entry->id,
            'name' => $entry->displayName(),
            'players' => (int) $entry->getAttribute('players_count'),
        ])->all());
    }

    /**
     * @param  Collection<int, ScheduleRow>  $rows
     * @return Step
     */
    private function step(Collection $rows): array
    {
        $onPitch = $rows->firstWhere('status', MatchPublicStatus::OnPitch);

        if ($onPitch !== null) {
            return $this->matchStep($onPitch, 'match', 'Na terenu', 'Nastavi upis');
        }

        $corrected = $rows->first(fn (ScheduleRow $row): bool => $row->match->isBeingCorrected());

        if ($corrected !== null) {
            return $this->matchStep($corrected, 'match', 'Ispravka', 'Nastavi ispravku');
        }

        $next = $rows->firstWhere('status', MatchPublicStatus::Next);

        if ($next !== null) {
            return $this->matchStep($next, 'start', 'Slijedi', 'Počni utakmicu');
        }

        if ((new TournamentSubmission($this->tournament))->problem() === null) {
            return $this->make('submission', 'Sve utakmice su završene', 'Upiši podatke i pošalji karton', 'Idi na predaju');
        }

        return $this->tournament->isFinals() ? $this->finalsStep() : $this->drawStep();
    }

    /** @return Step */
    private function drawStep(): array
    {
        if (! $this->tournament->matches()->exists()) {
            $teams = $this->teamCount();

            return $teams < 2
                ? $this->make('teams', 'Prvi korak', 'Upiši ekipe koje igraju', 'Upiši ekipe')
                : $this->make('draw', "Prijavljenih ekipa: {$teams}", 'Kad su sve ekipe upisane, napravi žrijeb', 'Idi na žrijeb');
        }

        try {
            $draw = (new KnockoutDraw($this->tournament))->next();
        } catch (DrawException $e) {
            // E.g. teams equal in a group: the message says what the delegate decides.
            return $this->make('draw', 'Žrijeb čeka', $e->getMessage(), 'Otvori žrijeb');
        }

        return $this->make('draw', 'Sljedeće na redu', match (true) {
            $draw->isFinal() => 'Napravi finale',
            $draw->reentries => 'Izvuci parove za dodatne prijave',
            default => $this->drawTitle((new RoundNames($this->tournament))->knockout($draw->round, $draw->entries->count())),
        }, 'Idi na žrijeb');
    }

    /** "2. krug" → "Izvuci parove 2. kruga"; "Polufinale" → "Izvuci parove za polufinale" */
    private function drawTitle(string $round): string
    {
        return str_ends_with($round, 'krug') ? "Izvuci parove {$round}a" : 'Izvuci parove za '.mb_strtolower($round);
    }

    /** @return Step */
    private function finalsStep(): array
    {
        $finals = new FinalsDraw($this->tournament);

        if ($finals->seeded()->isEmpty()) {
            return $this->make('draw', 'Prvi korak', 'Uzmi ekipe iz tabele lige', 'Idi na parove');
        }

        try {
            return $this->make('draw', 'Sljedeće na redu', "Napravi {$finals->nextRound()}", 'Idi na parove');
        } catch (DrawException $e) {
            return $this->make('draw', 'Parovi čekaju', $e->getMessage(), 'Otvori parove');
        }
    }

    /**
     * @param  'start'|'match'  $kind
     * @return Step
     */
    private function matchStep(ScheduleRow $row, string $kind, string $label, string $action): array
    {
        $pair = [(string) $row->match->homeEntry?->displayName(), (string) $row->match->awayEntry?->displayName()];

        return [
            ...$this->make($kind, "{$label}, {$row->number}. utakmica", implode(' – ', $pair), $action),
            'pair' => $pair,
            'matchId' => $row->match->id,
        ];
    }

    /**
     * @param  'teams'|'draw'|'start'|'match'|'submission'  $kind
     * @return Step
     */
    private function make(string $kind, string $label, string $title, string $action): array
    {
        return ['kind' => $kind, 'label' => $label, 'title' => $title, 'pair' => null, 'action' => $action, 'matchId' => null];
    }

    /** A re-entry is the same team, so it is not counted again. */
    private function teamCount(): int
    {
        return $this->tournament->registrations()
            ->where('status', RegistrationStatus::Registered)
            ->where('is_reentry', false)
            ->count();
    }
}
