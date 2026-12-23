<?php

namespace Tests\Feature\Delegate;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\League\KnockoutDraw;
use App\League\TournamentDay;
use App\Models\Charge;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * The first screen of the delegate: what he does next at every point of the tournament day.
 */
class TournamentDayTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    /** @return array{string, string} what to do, and its title */
    private function step(): array
    {
        $step = (new TournamentDay($this->tournament->refresh()))->summary()['step'];

        return [$step['kind'], $step['title']];
    }

    public function test_before_the_draw_teams_are_entered_first(): void
    {
        $this->tournament(status: TournamentStatus::Planned);
        $this->assertSame('teams', $this->step()[0]);

        $this->entry('Tržac');
        $this->assertSame('teams', $this->step()[0]);

        $this->entry('Gata');
        $this->assertSame('draw', $this->step()[0]);
    }

    public function test_matches_come_one_by_one_then_the_next_draw_and_submitting(): void
    {
        $this->tournament(status: TournamentStatus::InProgress);

        foreach (['A', 'B', 'C', 'D'] as $team) {
            $this->entry($team);
        }

        (new KnockoutDraw($this->tournament))->drawManual([
            [$this->entries['A']->id, $this->entries['B']->id],
            [$this->entries['C']->id, $this->entries['D']->id],
        ]);
        $this->assertSame(['start', 'A – B'], $this->step());

        [$first, $second] = GameMatch::query()->orderBy('match_no')->get()->all();
        $first->update(['status' => MatchStatus::InProgress]);
        $this->assertSame(['match', 'A – B'], $this->step());

        $this->finish($first, 'A');
        $this->assertSame(['start', 'C – D'], $this->step());

        $this->finish($second, 'C');
        $this->assertSame(['draw', 'Napravi finale'], $this->step());

        $this->matchNo = 2; // the draw made two matches
        $this->win('A', 'C', 2, MatchStage::Final);
        $this->assertSame('submission', $this->step()[0]);
    }

    public function test_the_next_round_is_named(): void
    {
        $this->tournament(status: TournamentStatus::InProgress);

        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $team) {
            $this->entry($team);
        }

        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);
        $this->win('E', 'F', 1);

        $this->assertSame(['draw', 'Izvuci parove 2. kruga'], $this->step());
    }

    public function test_it_counts_teams_matches_and_unpaid_fines(): void
    {
        $this->tournament(status: TournamentStatus::InProgress);

        foreach (['A', 'B', 'C'] as $team) {
            $this->entry($team);
        }

        // A re-entry is the same team, and a bye is not a match.
        $match = $this->win('A', 'B', 1);
        $this->bye('C', 1);
        $this->entry('B', reentryOf: 'B');

        foreach ([ChargeStatus::Unpaid, ChargeStatus::Paid] as $status) {
            Charge::create([
                'season_id' => $this->tournament->season_id,
                'team_id' => $this->entries['A']->team_id,
                'tournament_id' => $this->tournament->id,
                'match_id' => $match->id,
                'type' => ChargeType::RedCard,
                'amount' => 30,
                'status' => $status,
            ]);
        }

        $day = (new TournamentDay($this->tournament))->summary();

        $this->assertSame([3, 1, 1, 1], [$day['teams'], $day['matches'], $day['played'], $day['unpaid']]);
    }

    public function test_the_first_screen_shows_what_is_played_now_or_what_comes_first(): void
    {
        $delegate = User::factory()->create();
        $this->actingAs($delegate);

        foreach (['2027-06-18' => 'Drugi', '2027-06-11' => 'Prvi'] as $date => $name) {
            $this->tournament(status: TournamentStatus::Planned);
            $this->tournament->update(['delegate_id' => $delegate->id, 'name' => $name, 'starts_on' => $date, 'ends_on' => $date]);
        }

        $this->get(route('delegate.tournaments.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('current.name', 'Prvi')
                ->where('current.day.step.kind', 'teams')
                ->has('others', 1)
                ->where('others.0.name', 'Drugi'));

        $this->tournament(status: TournamentStatus::InProgress);
        $this->tournament->update(['delegate_id' => $delegate->id, 'name' => 'U toku']);

        $this->get(route('delegate.tournaments.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('current.name', 'U toku')
                ->has('others', 2));
    }

    public function test_the_first_screen_lists_the_matches_around_the_one_played_now(): void
    {
        $this->tournament(status: TournamentStatus::InProgress);

        foreach (['A', 'B', 'C', 'D'] as $team) {
            $this->entry($team);
        }

        $this->assertSame(['A', 'B', 'C', 'D'], array_column((new TournamentDay($this->tournament))->summary()['entered'], 'name'));

        foreach (range(1, 10) as $n) {
            $match = $this->win('A', 'B', 1);

            if ($n > 5) {
                $match->update(['status' => MatchStatus::Scheduled, 'home_score' => null, 'away_score' => null, 'winner_entry_id' => null]);
            }
        }

        $day = (new TournamentDay($this->tournament))->summary();

        $this->assertSame(
            ['finished', 'finished', 'finished', 'next', 'upcoming', 'upcoming', 'upcoming', 'upcoming'],
            array_column($day['schedule'], 'status'),
        );
        $this->assertSame([2, 1], $day['schedule'][0]['score']);
        $this->assertNull($day['schedule'][3]['score']);
        $this->assertSame([], $day['entered']);
        $this->assertSame(['paid' => 0, 'of' => 4], $day['entryFees']);
    }

    private function finish(GameMatch $match, string $winner): void
    {
        $match->update([
            'status' => MatchStatus::Finished,
            'home_score' => 2,
            'away_score' => 1,
            'winner_entry_id' => $this->entries[$winner]->id,
        ]);
    }
}
