<?php

namespace App\League;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\MatchPublicStatus;
use App\Enums\RegistrationStatus;
use App\Models\Charge;
use App\Models\Tournament;
use Illuminate\Support\Collection;

/**
 * How far the tournament day has come and the one thing the delegate does next, for the first
 * screen of his panel. Only reads; every rule stays in the classes that make the change.
 *
 * @phpstan-type Step array{kind: 'teams'|'draw'|'start'|'match'|'submission', label: string, title: string, action: string, matchId: int|null}
 */
final readonly class TournamentDay
{
    public function __construct(private Tournament $tournament) {}

    /** @return array{teams: int, matches: int, played: int, unpaidFines: int, step: Step} */
    public function summary(): array
    {
        $rows = (new MatchSchedule($this->tournament))->rows();

        return [
            'teams' => $this->teamCount(),
            'matches' => $rows->where('status', '!==', MatchPublicStatus::Cancelled)->count(),
            'played' => $rows->where('status', MatchPublicStatus::Finished)->count(),
            'unpaidFines' => Charge::query()
                ->where('tournament_id', $this->tournament->id)
                ->where('type', ChargeType::RedCard)
                ->where('status', ChargeStatus::Unpaid)
                ->count(),
            'step' => $this->step($rows),
        ];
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

        $next = $rows->firstWhere('status', MatchPublicStatus::Next);

        if ($next !== null) {
            return $this->matchStep($next, 'start', 'Sljedeće na redu', 'Počni utakmicu');
        }

        if ((new TournamentSubmission($this->tournament))->problem() === null) {
            return $this->make('submission', 'Sve utakmice su završene', 'Upiši najbolje i predaj turnir', 'Idi na predaju');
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
            default => "Izvuci parove {$draw->round}. kruga",
        }, 'Idi na žrijeb');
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
        $title = "{$row->match->homeEntry?->displayName()} – {$row->match->awayEntry?->displayName()}";

        return [...$this->make($kind, "{$label}, {$row->number}. utakmica", $title, $action), 'matchId' => $row->match->id];
    }

    /**
     * @param  'teams'|'draw'|'start'|'match'|'submission'  $kind
     * @return Step
     */
    private function make(string $kind, string $label, string $title, string $action): array
    {
        return ['kind' => $kind, 'label' => $label, 'title' => $title, 'action' => $action, 'matchId' => null];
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
