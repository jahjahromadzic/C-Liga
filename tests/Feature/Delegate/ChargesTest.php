<?php

namespace Tests\Feature\Delegate;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\TournamentStatus;
use App\Models\Charge;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, section 16.
 */
class ChargesTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private User $delegate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->delegate = User::factory()->create();
        $this->actingAs($this->delegate);
        $this->tournament(status: TournamentStatus::InProgress);
        $this->tournament->update(['delegate_id' => $this->delegate->id]);
        $this->entry('Tržac');
    }

    private function charge(?int $tournamentId, string $team = 'Tržac', ?Player $player = null): Charge
    {
        return Charge::create([
            'season_id' => $this->tournament->season_id,
            'team_id' => Team::firstOrCreate(['name' => $team])->id,
            'player_id' => $player?->id,
            'tournament_id' => $tournamentId,
            'type' => ChargeType::RedCard,
            'amount' => 30,
            'status' => ChargeStatus::Unpaid,
        ]);
    }

    public function test_he_sees_this_tournament_and_older_debts_of_its_teams(): void
    {
        $player = Player::create(['first_name' => 'Amar', 'last_name' => 'Begić']);
        $this->charge($this->tournament->id, player: $player);
        $this->charge(null);
        $this->charge(null, 'Ekipa koja nije ovdje');

        $this->get(route('delegate.charges.index', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('delegate/charges/index')
                ->has('unpaid', 2)
                ->where('unpaid.0.who', 'Begić Amar')
                ->where('unpaid.0.team', 'Tržac')
                ->where('unpaid.0.from', null)
                ->where('unpaid.1.who', 'Tržac')
                ->where('unpaid.1.from', 'ranije')
                ->has('settled', 0));
    }

    public function test_a_payment_is_recorded_and_can_be_taken_back(): void
    {
        $charge = $this->charge($this->tournament->id);

        $this->post(route('delegate.charges.pay', $this->tournament), ['charge_id' => $charge->id])->assertRedirect();
        $charge->refresh();
        $this->assertSame(ChargeStatus::Paid, $charge->status);
        $this->assertSame($this->delegate->id, $charge->received_by);

        $this->get(route('delegate.charges.index', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('unpaid', 0)
                ->has('settled', 1)
                ->where('settled.0.canTakeBack', true)
                ->where('collected', 30));

        $this->post(route('delegate.charges.take-back', $this->tournament), ['charge_id' => $charge->id]);
        $charge->refresh();
        $this->assertSame(ChargeStatus::Unpaid, $charge->status);
        $this->assertNull($charge->paid_at);
    }

    public function test_he_cannot_take_back_what_somebody_else_recorded(): void
    {
        $charge = $this->charge($this->tournament->id);
        $charge->update(['status' => ChargeStatus::Paid, 'paid_at' => now(), 'received_by' => User::factory()->create()->id]);

        $this->post(route('delegate.charges.take-back', $this->tournament), ['charge_id' => $charge->id]);

        $this->assertSame(ChargeStatus::Paid, $charge->refresh()->status);
    }

    public function test_he_cannot_touch_fines_of_teams_that_are_not_here(): void
    {
        $charge = $this->charge(null, 'Ekipa koja nije ovdje');

        $this->post(route('delegate.charges.pay', $this->tournament), ['charge_id' => $charge->id]);

        $this->assertSame(ChargeStatus::Unpaid, $charge->refresh()->status);
    }

    public function test_only_the_delegate_of_the_tournament_and_only_until_it_is_submitted(): void
    {
        $charge = $this->charge($this->tournament->id);
        $this->tournament->update(['status' => TournamentStatus::Submitted]);

        $this->get(route('delegate.charges.index', $this->tournament))->assertOk();
        $this->post(route('delegate.charges.pay', $this->tournament), ['charge_id' => $charge->id])->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->get(route('delegate.charges.index', $this->tournament))->assertForbidden();
    }
}
