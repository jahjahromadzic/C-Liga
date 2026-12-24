<?php

namespace App\League;

use App\Enums\CardType;
use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Models\Card;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Karton turnira: one page about the whole tournament and one with the order of all teams (ekipni
 * poredak) — docs/LEAGUE_RULES.md, section 17.
 * Everything is worked out from what was entered, so it always agrees with the results.
 *
 * @phpstan-type Row array{label: string, value: string|null}
 * @phpstan-type Standing array{place: int, name: string, points: string, earns: bool}
 * @phpstan-type CardData array{title: string, season: int, name: string, location: string, dates: string, podium: list<string>, thirdPlaceOpen: list<string>, final: string|null, figures: list<array{label: string, value: string}>, awards: list<array{label: string, value: string|null, detail: string}>, matches: list<Row>, money: list<Row>, people: list<Row>, extras: string|null, standings: list<Standing>, standingsNotes: list<string>, status: string, draft: bool}
 */
final class TournamentCard
{
    /** Teams that were registered but did not come: they and their players are not counted. */
    private const array ABSENT = [RegistrationStatus::NoShow, RegistrationStatus::Withdrawn];

    /** @var Collection<int, GameMatch>|null */
    private ?Collection $finished = null;

    public function __construct(private readonly Tournament $tournament) {}

    /** @return CardData */
    public function data(): array
    {
        $tournament = $this->tournament;
        $hasReentries = $tournament->registrations()->where('is_reentry', true)->exists();

        return [
            'title' => $tournament->isFinals() ? 'Finale lige' : "{$tournament->ordinal}. turnir",
            'season' => (int) $tournament->season?->year,
            'name' => $tournament->name,
            'location' => $tournament->location,
            'dates' => (new TournamentPage($tournament))->summary()['dates'],
            'podium' => $this->podium(),
            'thirdPlaceOpen' => $this->thirdPlaceOpen(),
            'final' => $this->finalResult(),
            'figures' => $this->figures(),
            'awards' => $this->awards(),
            'matches' => $this->matchRows(),
            'money' => [
                ['label' => 'Nagradni fond', 'value' => $this->money($tournament->prize_fund)],
                ['label' => 'Prva nagrada', 'value' => $this->money($tournament->first_prize)],
                ['label' => 'Kotizacija', 'value' => $this->money($tournament->entry_fee)],
                ['label' => 'Dokup', 'value' => $this->money($tournament->reentry_fee) ?? ($hasReentries ? null : 'nema')],
                ['label' => 'C-Duga', 'value' => $this->money($tournament->charity_amount)],
            ],
            'people' => [
                ['label' => 'Organizator', 'value' => $tournament->organizer_name],
                ['label' => 'Predsjednik odbora', 'value' => $tournament->organizer_president],
                ['label' => 'Voditelj', 'value' => $tournament->leader],
                ['label' => 'Delegat', 'value' => $tournament->delegate?->name],
                ['label' => 'Suci', 'value' => $tournament->referees],
                ['label' => 'Semafor', 'value' => $tournament->timekeeper],
                ['label' => 'Sanitet', 'value' => $tournament->medical_staff],
            ],
            'extras' => $tournament->extras,
            'standings' => $this->standings(),
            'standingsNotes' => $this->standingsNotes(),
            'status' => $this->status(),
            'draft' => ! $tournament->isHandedOver(),
        ];
    }

    /** @return list<string> first, second and (when it is known) third team */
    public function podium(): array
    {
        if ($this->tournament->isApproved()) {
            $entries = $this->tournament->registrations()
                ->whereBetween('placement', [1, 3])
                ->orderBy('placement')
                ->with('team')
                ->get();

            return array_values($entries->map(fn (TournamentTeam $entry): string => $entry->displayName())->all());
        }

        $known = $this->thirdPlaceOpen() === [] ? 3 : 2;
        $names = [];

        foreach ((new TournamentResult($this->tournament))->calculate() as $result) {
            if ($result->placement <= $known) {
                $names[] = $result->entry->displayName();
            }
        }

        return $names;
    }

    /** @return list<string> teams among which the admin still has to choose the third one (čl. 14.6) */
    public function thirdPlaceOpen(): array
    {
        if ($this->tournament->isApproved()) {
            return [];
        }

        $candidates = (new TournamentResult($this->tournament))->thirdPlaceCandidates();

        if (count($candidates) < 2) {
            return [];
        }

        $entries = $this->tournament->registrations()->with('team')->whereKey($candidates)->get();

        return array_values($entries->map(fn (TournamentTeam $entry): string => $entry->displayName())->all());
    }

    /** @return list<Standing> every registration, also re-entries and teams that did not come, as in the league's own document */
    private function standings(): array
    {
        $rows = [];

        if ($this->tournament->isApproved()) {
            foreach ($this->tournament->registrations()->with('team')->orderBy('placement')->get() as $entry) {
                $rows[] = $this->standing($entry, (int) $entry->placement, (int) $entry->points);
            }

            return $rows;
        }

        foreach ((new TournamentResult($this->tournament))->calculate() as $result) {
            $rows[] = $this->standing($result->entry, $result->placement, $result->points);
        }

        return $rows;
    }

    /** @return Standing */
    private function standing(TournamentTeam $entry, int $place, int $points): array
    {
        $earns = $entry->status->tookPart() && ! $entry->is_reentry && ! $this->tournament->isFinals();

        return [
            'place' => $place,
            'name' => $entry->displayName(),
            'points' => match (true) {
                $entry->status === RegistrationStatus::NoShow => 'nije došla',
                $entry->status === RegistrationStatus::Withdrawn => 'odustala',
                $entry->status === RegistrationStatus::Disqualified => 'diskvalifikovana',
                $this->tournament->isFinals() => '',
                default => $earns ? (string) $points : '-',
            },
            'earns' => $earns,
        ];
    }

    /** @return list<string> */
    private function standingsNotes(): array
    {
        $notes = [];

        if (! $this->tournament->isApproved()) {
            $third = $this->thirdPlaceOpen();
            $notes[] = 'Poredak još nije konačan, jer liga nije odobrila turnir.'
                .($third === [] ? '' : ' Treće mjesto bira admin: '.implode(' ili ', $third).'.');
        }

        if ($this->tournament->registrations()->where('is_reentry', true)->exists()) {
            $notes[] = '* Dodatna prijava, ne nosi bodove.';
        }

        if ($this->tournament->isFinals()) {
            $notes[] = 'Finale ne nosi bodove za tabelu lige.';
        }

        return $notes;
    }

    private function finalResult(): ?string
    {
        $final = $this->finished()->first(fn (GameMatch $match): bool => $match->stage === MatchStage::Final);

        return $final === null ? null : $this->result($final);
    }

    /** @return list<array{label: string, value: string}> */
    private function figures(): array
    {
        $players = $this->tournament->rosterEntries()
            ->whereHas('registration', fn ($query) => $query->whereNotIn('status', self::ABSENT))
            ->distinct()
            ->count('player_id');

        return [
            ['label' => 'ekipa', 'value' => (string) $this->entries()['came']],
            ['label' => 'igrača', 'value' => (string) $players],
            ['label' => 'utakmica', 'value' => (string) $this->finished()->count()],
            ['label' => 'golova', 'value' => (string) $this->goals()],
        ];
    }

    /** @return list<array{label: string, value: string|null, detail: string}> */
    private function awards(): array
    {
        $tournament = $this->tournament;
        $topScorer = $tournament->isHandedOver() ? $tournament->top_scorer_id : (new TournamentSubmission($tournament))->topScorerId();
        $goals = $topScorer === null ? 0 : $this->countedGoals()->where('player_id', $topScorer)->count();
        $fairPlay = $tournament->fair_play_team_id === null
            ? null
            : $tournament->registrations()->with('team')->where('team_id', $tournament->fair_play_team_id)->first();

        return [
            ['label' => 'Najbolji strijelac', ...$this->player($topScorer, $goals > 0 ? ", golova: {$goals}" : '')],
            ['label' => 'Najbolji igrač', ...$this->player($tournament->best_player_id)],
            ['label' => 'Najbolji vratar', ...$this->player($tournament->best_goalkeeper_id)],
            ['label' => 'Fair play ekipa', 'value' => $fairPlay?->nameHere(), 'detail' => ''],
        ];
    }

    /** @return array{value: string|null, detail: string} the player and the team he was at this tournament with */
    private function player(?int $id, string $more = ''): array
    {
        $player = $id === null ? null : Player::query()->find($id);

        if ($player === null) {
            return ['value' => null, 'detail' => ''];
        }

        $entry = TournamentPlayer::query()
            ->where('tournament_id', $this->tournament->id)
            ->where('player_id', $player->id)
            ->with('registration.team')
            ->first();

        return ['value' => $player->full_name, 'detail' => $entry?->registration?->nameHere().$more];
    }

    /** @return list<Row> */
    private function matchRows(): array
    {
        $tournament = $this->tournament;
        $matches = $this->finished();
        $count = $matches->count();
        $entries = $this->entries();
        [$yellow, $red] = $this->cards();
        $days = (int) $tournament->starts_on->diffInDays($tournament->ends_on) + 1;

        return [
            ['label' => 'Sistem', 'value' => $tournament->format->getLabel()],
            ['label' => 'Dana', 'value' => (string) $days],
            ['label' => 'Prijava', 'value' => (string) $entries['all'].($entries['absent'] > 0 ? " (nije došlo: {$entries['absent']})" : '')],
            ['label' => 'Golova po utakmici', 'value' => $this->average($this->goals(), $count)],
            ['label' => 'Različitih strijelaca', 'value' => (string) $this->countedGoals()->distinct()->count('player_id')],
            ['label' => 'Autogolova', 'value' => (string) $this->goalQuery()->where('is_own_goal', true)->count()],
            ['label' => 'Prekršaja', 'value' => $this->fouls()],
            ['label' => 'Žutih kartona', 'value' => (string) $yellow],
            ['label' => 'Crvenih kartona', 'value' => (string) $red],
            ['label' => 'Odlučeno penalima', 'value' => (string) $matches->filter(fn (GameMatch $match): bool => $match->wentToPenalties())->count()],
            ['label' => 'Službenih rezultata', 'value' => (string) $matches->filter(fn (GameMatch $match): bool => $match->isForfeit())->count()],
            ['label' => 'Ukupno minuta', 'value' => (string) ($count * $tournament->match_minutes)],
            ['label' => 'Najveći rezultat', 'value' => $this->biggestWin()],
        ];
    }

    /** @return array{all: int, came: int, absent: int} registrations; a re-entry is not another team */
    private function entries(): array
    {
        $entries = $this->tournament->registrations()->get();
        $teams = $entries->where('is_reentry', false);
        $absent = $teams->filter(fn (TournamentTeam $entry): bool => in_array($entry->status, self::ABSENT, true))->count();

        return ['all' => $entries->count(), 'came' => $teams->count() - $absent, 'absent' => $absent];
    }

    /** @return array{int, int} yellow cards and players sent off (two yellows are a red card) */
    private function cards(): array
    {
        $cards = Card::query()->whereIn('match_id', $this->finished()->modelKeys())->get();
        $sentOff = $cards
            ->groupBy(fn (Card $card): string => "{$card->match_id}-{$card->player_id}")
            ->filter(fn ($own): bool => Discipline::sentOff(
                $own->where('type', CardType::Yellow)->count(),
                $own->where('type', CardType::Red)->count(),
            ));

        return [$cards->where('type', CardType::Yellow)->count(), $sentOff->count()];
    }

    /** "142 (5,3 po utakmici)"; a note when they were not entered for every match. */
    private function fouls(): ?string
    {
        $played = $this->finished()->reject(fn (GameMatch $match): bool => $match->isForfeit());
        $entered = $played->filter(fn (GameMatch $match): bool => $match->hasFouls());

        if ($entered->isEmpty()) {
            return null;
        }

        $total = (int) $entered->sum(fn (GameMatch $match): int => (int) $match->home_fouls + (int) $match->away_fouls);
        $note = $entered->count() < $played->count()
            ? "upisano {$entered->count()} od {$played->count()} utakmica"
            : $this->average($total, $entered->count()).' po utakmici';

        return "{$total} ({$note})";
    }

    private function biggestWin(): ?string
    {
        $match = $this->finished()
            ->reject(fn (GameMatch $match): bool => $match->isForfeit() || $match->wentToPenalties())
            ->sortByDesc(fn (GameMatch $match): array => [
                abs((int) $match->home_score - (int) $match->away_score),
                (int) $match->home_score + (int) $match->away_score,
            ])
            ->first();

        return $match === null ? null : $this->result($match);
    }

    /** "FC Rujnica – Kebab Kakadu 4:2", the winner first. */
    private function result(GameMatch $match): string
    {
        $home = [(string) $match->homeEntry?->displayName(), (int) $match->home_score, (int) $match->home_penalties];
        $away = [(string) $match->awayEntry?->displayName(), (int) $match->away_score, (int) $match->away_penalties];
        [$first, $second] = $match->winner_entry_id === $match->away_entry_id ? [$away, $home] : [$home, $away];
        $penalties = $match->wentToPenalties() ? ", penali {$first[2]}:{$second[2]}" : '';

        return "{$first[0]} – {$second[0]} {$first[1]}:{$second[1]}{$penalties}";
    }

    private function goals(): int
    {
        return (int) $this->finished()
            // At the Finale the 3:0 of an awarded match is not in the total (čl. 5.9), elsewhere it is (čl. 5.13).
            ->reject(fn (GameMatch $match): bool => $match->isForfeit() && $this->tournament->isFinals())
            ->sum(fn (GameMatch $match): int => (int) $match->home_score + (int) $match->away_score);
    }

    /** @return Builder<Goal> goals that count for scorers (čl. 5.13) */
    private function countedGoals(): Builder
    {
        return $this->goalQuery()->where('is_own_goal', false)->whereNotNull('player_id');
    }

    /** @return Builder<Goal> */
    private function goalQuery(): Builder
    {
        return Goal::query()->whereHas('match', fn ($query) => $query
            ->where('tournament_id', $this->tournament->id)
            ->where('status', MatchStatus::Finished)
            ->where('result_type', '!=', MatchResultType::Forfeit));
    }

    /** @return Collection<int, GameMatch> finished matches, without byes */
    private function finished(): Collection
    {
        return $this->finished ??= $this->tournament->matches()
            ->where('status', MatchStatus::Finished)
            ->whereNotNull('away_entry_id')
            ->with(['homeEntry.team', 'awayEntry.team'])
            ->get();
    }

    private function status(): string
    {
        $tournament = $this->tournament;

        if (! $tournament->isHandedOver()) {
            return 'Nacrt. Turnir još nije poslan adminu.';
        }

        return trim("Poslao {$tournament->delegate?->name} {$this->moment($tournament->submitted_at)}").', '
            .($tournament->isApproved() ? trim("liga potvrdila {$this->moment($tournament->approved_at)}") : 'čeka potvrdu lige.');
    }

    private function moment(?CarbonImmutable $time): string
    {
        return $time === null ? '' : $time->isoFormat('D. M. YYYY.');
    }

    private function average(int $total, int $count): string
    {
        return $count === 0 ? '0' : number_format($total / $count, 1, ',', '.');
    }

    /** "7.500 KM" or "701,20 KM" */
    private function money(mixed $amount): ?string
    {
        if (! is_numeric($amount)) {
            return null;
        }

        $amount = (float) $amount;

        return number_format($amount, floor($amount) === $amount ? 0 : 2, ',', '.').' KM';
    }
}
