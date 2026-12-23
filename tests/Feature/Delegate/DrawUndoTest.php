<?php

namespace Tests\Feature\Delegate;

use App\Enums\MatchResultType;
use App\Enums\MatchStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\League\DrawUndo;
use App\League\GroupDraw;
use App\League\KnockoutDraw;
use App\League\MatchResult;
use App\Models\GameMatch;
use App\Models\TournamentGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, section 13.
 */
class DrawUndoTest extends TestCase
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

    private function undo(): void
    {
        $this->post(route('delegate.draw.undo', $this->tournament))->assertRedirect();
        $this->tournament->refresh();
    }

    public function test_the_first_draw_can_be_made_again_with_another_system(): void
    {
        $this->start('A', 'B', 'C', 'D');
        $this->post(route('delegate.draw.knockout', $this->tournament), ['mode' => 'random']);

        $this->get(route('delegate.draw.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('undo', ['title' => '1. krug', 'groups' => false, 'matches' => 2]));

        $this->undo();
        $this->assertSame(0, GameMatch::count());
        $this->assertSame(TournamentStatus::Planned, $this->tournament->status);

        $this->post(route('delegate.draw.groups', $this->tournament), ['mode' => 'random', 'group_count' => 2, 'advance' => 1]);
        $this->assertSame(2, TournamentGroup::count());

        $this->undo();
        $this->assertSame([0, 0], [TournamentGroup::count(), GameMatch::count()]);
        $this->assertNull($this->entries['A']->refresh()->group_id);
    }

    public function test_only_the_last_round_is_taken_back(): void
    {
        $this->start('A', 'B', 'C', 'D');
        $draw = new KnockoutDraw($this->tournament);
        $draw->drawManual([[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D')]]);

        foreach (GameMatch::all() as $match) {
            (new MatchResult)->finish($match, 1, 0);
        }

        $draw->drawRandom(thirdPlaceMatch: true);
        $this->assertSame(4, GameMatch::count());

        $this->undo();
        $this->assertSame(2, GameMatch::where('status', MatchStatus::Finished)->count());
        $this->assertSame(2, GameMatch::count());
        $this->assertSame(TournamentStatus::InProgress, $this->tournament->status);

        // Round 1 was played, so it stays.
        $this->undo();
        $this->assertSame(2, GameMatch::count());
    }

    public function test_not_after_a_match_of_the_draw_has_started(): void
    {
        $this->start('A', 'B', 'C', 'D');
        (new KnockoutDraw($this->tournament))->drawRandom();
        (new MatchResult)->start(GameMatch::firstOrFail());

        $this->assertNull((new DrawUndo($this->tournament))->available());
        $this->undo();
        $this->assertSame(2, GameMatch::count());
    }

    public function test_the_bye_comes_back_when_the_draw_of_reentries_is_taken_back(): void
    {
        $this->start('A', 'B', 'C');
        $draw = new KnockoutDraw($this->tournament);
        $draw->drawManual([[$this->id('A'), $this->id('B')]], $this->id('C'));
        (new MatchResult)->finish(GameMatch::where('result_type', MatchResultType::Played)->firstOrFail(), 1, 0);

        $this->entry('B', reentryOf: 'B');
        $draw->drawManual([[$this->id('B*'), $this->id('C')]]);
        $this->assertSame(0, GameMatch::where('result_type', MatchResultType::Bye)->count());

        $this->undo();

        $bye = GameMatch::where('result_type', MatchResultType::Bye)->sole();
        $this->assertSame([$this->id('C'), null, $this->id('C')], [$bye->home_entry_id, $bye->away_entry_id, $bye->winner_entry_id]);
        $this->assertSame(MatchStatus::Finished, $bye->status);
        $this->assertSame(2, GameMatch::count());
        $this->assertTrue($draw->next()->reentries);
    }

    public function test_group_results_stay_when_the_knockout_is_taken_back(): void
    {
        $this->start('A', 'B', 'C', 'D');
        $this->tournament->update(['format' => TournamentFormat::GroupsKnockout]);
        (new GroupDraw($this->tournament))->drawManual(['A' => [$this->id('A'), $this->id('B')], 'B' => [$this->id('C'), $this->id('D')]], 1);

        foreach (GameMatch::all() as $match) {
            (new MatchResult)->finish($match, 1, 0);
        }

        (new KnockoutDraw($this->tournament))->drawCrossGroups();
        $this->undo();

        $this->assertSame(2, GameMatch::count());
        $this->assertSame(2, TournamentGroup::count());
        $this->assertTrue((new KnockoutDraw($this->tournament))->next()->isFinal());
    }

    public function test_only_his_tournament_until_it_is_submitted(): void
    {
        $this->start('A', 'B');
        (new KnockoutDraw($this->tournament))->drawRandom();
        $this->tournament->update(['status' => TournamentStatus::Submitted]);
        $this->post(route('delegate.draw.undo', $this->tournament))->assertForbidden();

        $this->tournament->update(['status' => TournamentStatus::InProgress]);
        $this->actingAs(User::factory()->create())
            ->post(route('delegate.draw.undo', $this->tournament))->assertForbidden();
        $this->assertSame(1, GameMatch::count());
    }
}
