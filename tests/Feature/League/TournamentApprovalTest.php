<?php

namespace Tests\Feature\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\League\ApprovalException;
use App\League\TournamentApproval;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentApprovalTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    /** A 4-team knockout with a match for 3rd place: A wins, C third. */
    private function finishedTournament(TournamentStatus $status = TournamentStatus::Submitted): void
    {
        $this->tournament(status: $status);
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->entry($name);
        }

        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);
        $this->win('B', 'D', 2, MatchStage::ThirdPlace);
        $this->win('A', 'C', 2, MatchStage::Final);
        $this->completeCard();
    }

    public function test_a_card_with_missing_data_cannot_be_approved(): void
    {
        $this->finishedTournament();
        $this->tournament->update(['charity_amount' => null]); // cleared by the admin after it was sent

        $this->assertThrows(fn () => (new TournamentApproval)->approve($this->tournament, $this->admin), ApprovalException::class, 'C-Duga');
        $this->assertSame(TournamentStatus::Submitted, $this->tournament->refresh()->status);
    }

    public function test_approving_stores_placing_and_points_and_locks_the_tournament(): void
    {
        $this->finishedTournament();

        (new TournamentApproval)->approve($this->tournament, $this->admin);

        $this->tournament->refresh();
        $this->assertSame(TournamentStatus::Approved, $this->tournament->status);
        $this->assertSame($this->admin->id, $this->tournament->approved_by);
        $this->assertNotNull($this->tournament->approved_at);

        $stored = fn (string $name): array => [
            $this->entries[$name]->refresh()->placement,
            $this->entries[$name]->round_reached,
            $this->entries[$name]->points,
        ];

        $this->assertSame([1, 2, 7], $stored('A'));
        $this->assertSame([2, 1, 3], $stored('C'));
        $this->assertSame([3, 0, 1], $stored('B')); // third with 0 rounds won: no bonus
        $this->assertSame([4, 0, 1], $stored('D'));
    }

    public function test_only_a_submitted_tournament_can_be_approved(): void
    {
        $this->finishedTournament(TournamentStatus::InProgress);

        $this->expectException(ApprovalException::class);
        $this->expectExceptionMessage('Odobriti se može samo predan turnir.');

        (new TournamentApproval)->approve($this->tournament, $this->admin);
    }

    public function test_a_tournament_with_an_unplayed_match_cannot_be_approved(): void
    {
        $this->finishedTournament();
        GameMatch::create([
            'tournament_id' => $this->tournament->id,
            'stage' => MatchStage::Knockout,
            'round' => 1,
            'match_no' => 99,
            'home_entry_id' => $this->entries['A']->id,
            'away_entry_id' => $this->entries['D']->id,
            'result_type' => MatchResultType::Played,
            'status' => MatchStatus::Scheduled,
        ]);

        $this->expectException(ApprovalException::class);
        $this->expectExceptionMessage('Turnir ima 1 neodigranih utakmica.');

        (new TournamentApproval)->approve($this->tournament, $this->admin);
    }

    public function test_a_tournament_without_a_final_cannot_be_approved(): void
    {
        $this->tournament();
        $this->entry('A');
        $this->entry('B');
        $this->win('A', 'B', 1);

        $this->expectException(ApprovalException::class);
        $this->expectExceptionMessage('Turnir nema odigrano finale s pobjednikom.');

        (new TournamentApproval)->approve($this->tournament, $this->admin);
    }

    public function test_third_place_must_be_chosen_when_two_teams_lost_in_the_semi_finals(): void
    {
        $this->tournament();
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->entry($name);
        }
        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);
        $this->win('A', 'C', 2, MatchStage::Final);

        $this->completeCard();

        $approval = new TournamentApproval;

        try {
            $approval->approve($this->tournament, $this->admin);
            $this->fail('Approval without a third-place choice should fail.');
        } catch (ApprovalException $e) {
            $this->assertStringContainsString('izaberite trećeplasiranu ekipu', $e->getMessage());
        }

        $approval->approve($this->tournament, $this->admin, thirdPlaceEntryId: $this->entries['D']->id);

        $this->assertSame(3, $this->entries['D']->refresh()->placement);
        $this->assertSame(4, $this->entries['B']->refresh()->placement);
    }

    public function test_reopening_removes_the_snapshot(): void
    {
        $this->finishedTournament();
        $approval = new TournamentApproval;
        $approval->approve($this->tournament, $this->admin);

        $approval->reopen($this->tournament);

        $this->tournament->refresh();
        $this->assertSame(TournamentStatus::Submitted, $this->tournament->status);
        $this->assertNull($this->tournament->approved_at);
        $this->assertNull($this->tournament->approved_by);
        $this->assertNull($this->entries['A']->refresh()->points);
        $this->assertNull($this->entries['A']->placement);
    }

    public function test_only_an_approved_tournament_can_be_reopened(): void
    {
        $this->finishedTournament();

        $this->expectException(ApprovalException::class);

        (new TournamentApproval)->reopen($this->tournament);
    }
}
