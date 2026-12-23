<?php

namespace Tests\Feature\Delegate;

use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\League\GroupDraw;
use App\League\KnockoutDraw;
use App\League\MatchException;
use App\League\MatchResult;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, sections 1.5, 4, 9 and 10.
 */
class ReentryAndGroupsTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private function start(string ...$teams): void
    {
        $delegate = User::factory()->create();
        $this->actingAs($delegate);
        $this->tournament(status: TournamentStatus::Planned);
        $this->tournament->update(['delegate_id' => $delegate->id]);

        foreach ($teams as $team) {
            $this->entry($team);
        }
    }

    private function id(string $entry): int
    {
        return $this->entries[$entry]->id;
    }

    /** A–B and C–D; A and C win. */
    private function roundOne(): void
    {
        $this->start('A', 'B', 'C', 'D');
        (new KnockoutDraw($this->tournament))->drawManual([[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D')]]);

        foreach (GameMatch::all() as $match) {
            (new MatchResult)->finish($match, 1, 0);
        }
    }

    private function reenter(string $team): void
    {
        $this->post(route('delegate.reentries.store', [$this->tournament, $this->id($team)]))->assertRedirect();
    }

    private function reentry(string $team): ?TournamentTeam
    {
        return TournamentTeam::query()->where('reentry_of_id', $this->id($team))->first();
    }

    public function test_teams_that_lost_enter_again_and_play_with_their_own_players(): void
    {
        $this->roundOne();
        foreach (['B', 'D'] as $team) {
            foreach (range(1, 3) as $n) {
                $player = Player::create(['first_name' => 'Test', 'last_name' => "{$team}{$n}"]);
                TournamentPlayer::create(['tournament_team_id' => $this->id($team), 'player_id' => $player->id]);
            }
        }

        $this->reenter('B');
        $this->reenter('D');

        $this->get(route('delegate.draw.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('reentries.eligible', 0)
                ->has('reentries.waiting', 2)
                ->where('draw.title', 'Dodatne prijave, 1. krug')
                ->where('draw.isFinal', false)
                ->has('draw.teams', 2));

        $this->post(route('delegate.draw.knockout', $this->tournament), ['mode' => 'random']);
        $match = GameMatch::query()->where('status', MatchStatus::Scheduled)->firstOrFail();
        $scorer = Player::query()->where('last_name', 'B1')->firstOrFail();

        $this->post(route('delegate.matches.goal', [$this->tournament, $match]), [
            'entry_id' => $this->reentry('B')?->id, 'player_id' => $scorer->id, 'own_goal' => false, 'seen' => 0,
        ]);
        $this->assertSame($scorer->id, Goal::firstOrFail()->player_id);

        $this->post(route('delegate.matches.finish', [$this->tournament, $match]), ['seen' => 1]);
        $this->get(route('delegate.draw.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('draw.title', '2. krug')->has('draw.teams', 3)->has('reentries.eligible', 0));
    }

    public function test_only_a_team_that_lost_may_enter_again_and_only_once(): void
    {
        $this->roundOne();

        $this->reenter('A');
        $this->assertNull($this->reentry('A'));

        $this->reenter('B');
        $this->reenter('B');
        $this->assertSame(1, TournamentTeam::where('is_reentry', true)->count());

        $this->delete(route('delegate.reentries.destroy', [$this->tournament, $this->reentry('B')]));
        $this->assertNull($this->reentry('B'));
    }

    public function test_no_reentry_after_round_two_is_drawn_or_for_an_absent_team(): void
    {
        $this->roundOne();
        $match = GameMatch::query()->where('away_entry_id', $this->id('D'))->firstOrFail();
        (new MatchResult)->reopen($match);
        (new MatchResult)->noShow($match, $this->id('D'), User::firstOrFail());

        $this->reenter('D');
        $this->assertNull($this->reentry('D'));

        (new KnockoutDraw($this->tournament->refresh()))->drawRandom();
        $this->reenter('B');
        $this->assertNull($this->reentry('B'));
    }

    /** Group A: everybody won once, 1:0. Group B: B1 first. One team goes through. */
    private function tiedGroup(): void
    {
        $this->start('A1', 'A2', 'A3', 'B1', 'B2', 'B3');
        $this->tournament->update(['format' => 'groups_knockout']);
        (new GroupDraw($this->tournament->refresh()))->drawManual([
            'A' => [$this->id('A1'), $this->id('A2'), $this->id('A3')],
            'B' => [$this->id('B1'), $this->id('B2'), $this->id('B3')],
        ], 1);

        foreach ([['A1', 'A2'], ['A2', 'A3'], ['A3', 'A1'], ['B1', 'B2'], ['B1', 'B3'], ['B2', 'B3']] as [$winner, $loser]) {
            $ids = [$this->id($winner), $this->id($loser)];
            $match = GameMatch::query()->whereIn('home_entry_id', $ids)->whereIn('away_entry_id', $ids)->firstOrFail();
            $home = $match->home_entry_id === $ids[0];
            (new MatchResult)->finish($match, $home ? 1 : 0, $home ? 0 : 1);
        }
    }

    public function test_the_delegate_decides_when_teams_are_completely_equal(): void
    {
        $this->tiedGroup();
        $this->get(route('delegate.draw.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('draw.stage', 'waiting')
                ->has('groups.0.tie', 3)
                ->where('groups.0.decided', false)
                ->has('groups.1.tie', 0)
                ->where('groups.1.rows.0.name', 'B1')
                ->where('groups.1.rows.0.points', 6));

        $url = route('delegate.draw.tie', [$this->tournament, $this->tournament->groups()->firstOrFail()]);
        $this->post($url, ['order' => [$this->id('A3'), $this->id('A1')]]); // one is missing
        $this->assertNull($this->entries['A3']->refresh()->group_position);

        $this->post($url, ['order' => [$this->id('A3'), $this->id('A1'), $this->id('A2')]]);
        $this->get(route('delegate.draw.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('draw.stage', 'next')
                ->where('draw.isFinal', true)
                ->where('groups.0.decided', true)
                ->where('groups.0.rows.0.name', 'A3'));
    }

    public function test_a_group_result_is_corrected_after_the_knockout_draw_only_if_the_same_teams_go_through(): void
    {
        $this->tiedGroup();
        $group = $this->tournament->groups()->firstOrFail();
        $this->post(route('delegate.draw.tie', [$this->tournament, $group]), ['order' => [$this->id('A3'), $this->id('A1'), $this->id('A2')]]);
        (new KnockoutDraw($this->tournament->refresh()))->drawRandom();

        $correct = function (string $winner, string $loser, int $goals): void {
            $ids = [$this->id($winner), $this->id($loser)];
            $match = GameMatch::query()->whereNotNull('group_id')->whereIn('home_entry_id', $ids)->whereIn('away_entry_id', $ids)->firstOrFail();
            $home = $match->home_entry_id === $ids[0];
            (new MatchResult)->reopen($match);
            (new MatchResult)->finish($match, $home ? $goals : 0, $home ? 0 : $goals);
        };

        // Still equal: the order that was decided stays.
        $correct('A1', 'A2', 1);
        $this->assertSame(1, $this->entries['A3']->refresh()->group_position);

        // Goals decide now: A3 is still first, and A1 falls behind A2.
        $correct('A3', 'A1', 2);
        $this->assertSame([1, 2, 3], array_map(fn (string $name): ?int => $this->entries[$name]->refresh()->group_position, ['A3', 'A2', 'A1']));

        // A1 would go through instead of A3, who already plays the final.
        $this->assertThrows(fn () => $correct('A1', 'A2', 5), MatchException::class);
    }

    public function test_correcting_a_group_result_takes_the_decision_back(): void
    {
        $this->tiedGroup();
        $group = $this->tournament->groups()->firstOrFail();
        $this->post(route('delegate.draw.tie', [$this->tournament, $group]), ['order' => [$this->id('A3'), $this->id('A1'), $this->id('A2')]]);

        $this->post(route('delegate.matches.reopen', [$this->tournament, GameMatch::where('group_id', $group->id)->firstOrFail()]));

        $this->assertNull($this->entries['A3']->refresh()->group_position);
    }
}
