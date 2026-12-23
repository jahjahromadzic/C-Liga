<?php

namespace Tests\Feature\Delegate;

use App\Enums\TournamentStatus;
use App\Enums\UserRole;
use App\Models\Season;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Who may open the delegate panel, and what he sees there.
 */
class DelegateAccessTest extends TestCase
{
    use RefreshDatabase;

    private function tournament(?User $delegate, string $name = 'Test Cup', TournamentStatus $status = TournamentStatus::Planned): Tournament
    {
        $season = Season::firstOrCreate(['year' => 2027], ['name' => 'C-Liga 2027', 'status' => 'active']);

        return Tournament::create([
            'season_id' => $season->id,
            'delegate_id' => $delegate?->id,
            'ordinal' => Tournament::count() + 1,
            'name' => $name,
            'location' => 'Cazin',
            'starts_on' => '2027-06-11',
            'ends_on' => '2027-06-13',
            'status' => $status,
        ]);
    }

    public function test_guests_must_sign_in(): void
    {
        $this->get(route('delegate.tournaments.index'))->assertRedirect(route('login'));
    }

    public function test_a_delegate_sees_only_his_tournaments(): void
    {
        $delegate = User::factory()->create();
        $this->tournament($delegate, 'Moj Cup');
        $this->tournament(User::factory()->create(), 'Tuđi Cup');
        $this->tournament(null, 'Bez delegata');

        $this->actingAs($delegate)
            ->get(route('delegate.tournaments.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('delegate/tournaments/index')
                ->has('current', 1)
                ->where('current.0.name', 'Moj Cup')
                ->has('others', 0));
    }

    public function test_a_delegate_opens_his_tournament_but_not_another_one(): void
    {
        $delegate = User::factory()->create();
        $mine = $this->tournament($delegate);
        $other = $this->tournament(User::factory()->create());

        $this->actingAs($delegate)
            ->get(route('delegate.tournaments.show', $mine))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('delegate/tournaments/show')
                ->where('tournament.id', $mine->id)
                ->where('canEnterData', true));

        $this->get(route('delegate.tournaments.show', $other))->assertForbidden();
    }

    public function test_an_admin_opens_every_tournament(): void
    {
        $tournament = $this->tournament(User::factory()->create());

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->get(route('delegate.tournaments.show', $tournament))
            ->assertOk();
    }

    public function test_nothing_can_be_entered_after_the_tournament_is_submitted(): void
    {
        $delegate = User::factory()->create();

        foreach ([TournamentStatus::Submitted, TournamentStatus::Approved] as $status) {
            $tournament = $this->tournament($delegate, status: $status);

            $this->assertTrue($delegate->can('openDelegatePanel', $tournament));
            $this->assertFalse($delegate->can('enterData', $tournament));
        }
    }

    public function test_an_inactive_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.inactive')]);

        $this->assertGuest();
    }

    public function test_a_wrong_password_does_not_reveal_that_the_account_is_inactive(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    public function test_a_user_deactivated_while_signed_in_is_signed_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->get(route('delegate.tournaments.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
