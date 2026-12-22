<?php

namespace Tests\Feature\Delegate;

use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, sections 9, 10 and 13.
 */
class DrawTest extends TestCase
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

    private function homeWinsAll(): void
    {
        foreach ($this->tournament->matches()->where('status', MatchStatus::Scheduled)->get() as $match) {
            $match->update(['home_score' => 1, 'away_score' => 0, 'winner_entry_id' => $match->home_entry_id, 'status' => MatchStatus::Finished]);
        }
    }

    private function assertStage(string $stage, ?string $title = null): void
    {
        $this->get(route('delegate.draw.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('delegate/draw/index')
                ->where('draw.stage', $stage)
                ->when($title !== null, fn (AssertableInertia $page) => $page->where('draw.title', $title)));
    }

    public function test_a_knockout_from_the_first_draw_to_the_final(): void
    {
        $this->start('A', 'B', 'C', 'D');
        $this->assertStage('first');

        $this->post(route('delegate.draw.knockout', $this->tournament), ['mode' => 'random']);
        $this->assertSame(2, GameMatch::count());
        $this->assertStage('waiting');

        $this->homeWinsAll();
        $this->assertStage('next', 'Finale');

        $this->post(route('delegate.draw.knockout', $this->tournament), ['mode' => 'random', 'third_place' => true]);
        $this->assertSame(1, GameMatch::where('stage', MatchStage::ThirdPlace)->count());
        $this->assertStage('done');
    }

    public function test_a_physical_draw_is_saved_in_the_drawn_order(): void
    {
        $this->start('A', 'B', 'C');

        $this->post(route('delegate.draw.knockout', $this->tournament), [
            'mode' => 'manual',
            'pairs' => [[$this->id('C'), $this->id('A')]],
            'bye' => $this->id('B'),
        ]);

        $match = GameMatch::orderBy('match_no')->firstOrFail();
        $this->assertSame([$this->id('C'), $this->id('A')], [$match->home_entry_id, $match->away_entry_id]);
        $this->assertSame(2, GameMatch::count());
    }

    public function test_the_delegate_chooses_groups_whatever_was_set_before(): void
    {
        $this->start('A', 'B', 'C', 'D', 'E', 'F');
        $this->assertSame(TournamentFormat::Knockout, $this->tournament->format);

        $this->post(route('delegate.draw.groups', $this->tournament), ['mode' => 'random', 'group_count' => 2, 'advance' => 2]);

        $this->assertSame(TournamentFormat::GroupsKnockout, $this->tournament->refresh()->format);
        $this->assertSame(2, $this->tournament->groups()->count());
        $this->assertSame(6, GameMatch::where('stage', MatchStage::Group)->count());
    }

    public function test_the_system_cannot_be_changed_after_the_first_draw(): void
    {
        $this->start('A', 'B', 'C', 'D', 'E', 'F');
        $this->post(route('delegate.draw.knockout', $this->tournament), ['mode' => 'random']);

        $this->post(route('delegate.draw.groups', $this->tournament), ['mode' => 'random', 'group_count' => 2, 'advance' => 1]);

        $this->assertSame(TournamentFormat::Knockout, $this->tournament->refresh()->format);
        $this->assertSame(0, $this->tournament->groups()->count());
    }

    public function test_a_refused_draw_changes_nothing(): void
    {
        $this->start('A', 'B', 'C', 'D', 'E', 'F');

        // F is missing, so the groups are refused and the system stays as it was.
        $this->post(route('delegate.draw.groups', $this->tournament), [
            'mode' => 'manual', 'advance' => 1,
            'groups' => [[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D'), $this->id('E')]],
        ])->assertRedirect();

        $this->assertSame(TournamentFormat::Knockout, $this->tournament->refresh()->format);
        $this->assertStage('first');
    }

    public function test_groups_drawn_by_hand_and_then_group_against_group(): void
    {
        $this->start('A1', 'A2', 'A3', 'B1', 'B2', 'B3');
        $this->post(route('delegate.draw.groups', $this->tournament), [
            'mode' => 'manual', 'advance' => 1,
            'groups' => [[$this->id('A1'), $this->id('A2'), $this->id('A3')], [$this->id('B1'), $this->id('B2'), $this->id('B3')]],
        ]);
        $this->assertStage('waiting');

        // The first team of each group wins its matches, the second beats the third.
        foreach ($this->tournament->matches()->get() as $match) {
            $winner = min($match->home_entry_id, $match->away_entry_id);
            $match->update([
                'home_score' => $winner === $match->home_entry_id ? 1 : 0,
                'away_score' => $winner === $match->home_entry_id ? 0 : 1,
                'winner_entry_id' => $winner,
                'status' => MatchStatus::Finished,
            ]);
        }
        $this->get(route('delegate.draw.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('draw.stage', 'next')->where('draw.canCross', true));

        $this->post(route('delegate.draw.crosswise', $this->tournament));

        $final = GameMatch::where('stage', MatchStage::Final)->firstOrFail();
        $this->assertSame([$this->id('A1'), $this->id('B1')], [$final->home_entry_id, $final->away_entry_id]);
    }

    public function test_another_delegate_cannot_draw(): void
    {
        $this->start('A', 'B');
        $this->actingAs(User::factory()->create());

        $this->post(route('delegate.draw.knockout', $this->tournament), ['mode' => 'random'])->assertForbidden();
        $this->assertSame(0, GameMatch::count());
    }
}
