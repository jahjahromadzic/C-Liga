<?php

namespace Tests\Feature\Admin;

use App\Enums\TournamentStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Tournaments\Pages\CreateTournament;
use App\Filament\Resources\Tournaments\Pages\EditTournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

class TournamentFormTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
    }

    public function test_an_approved_tournament_locks_everything_that_affects_points(): void
    {
        $this->tournament(status: TournamentStatus::Approved);

        Livewire::test(EditTournament::class, ['record' => $this->tournament->id])
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsDisabled('status')
            ->assertFormFieldIsEnabled('charity_amount')
            ->fillForm(['name' => 'Novi naziv', 'status' => TournamentStatus::Planned->value, 'charity_amount' => 350])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->tournament->refresh();
        $this->assertSame('Test Cup', $this->tournament->name);
        $this->assertSame(TournamentStatus::Approved, $this->tournament->status);
        $this->assertSame('350.00', $this->tournament->charity_amount);
    }

    public function test_money_is_saved_on_an_approved_tournament(): void
    {
        $this->tournament(status: TournamentStatus::Approved);

        Livewire::test(EditTournament::class, ['record' => $this->tournament->id])
            ->fillForm(['entry_fee' => 200])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->tournament->refresh();
        $this->assertSame('200.00', $this->tournament->entry_fee);
        $this->assertSame(TournamentStatus::Approved, $this->tournament->status);
    }

    public function test_a_submitted_tournament_can_go_back_to_the_delegate(): void
    {
        $this->tournament(status: TournamentStatus::Submitted);

        Livewire::test(EditTournament::class, ['record' => $this->tournament->id])
            ->callAction('return')
            ->assertActionHidden('return');

        $this->assertSame(TournamentStatus::InProgress, $this->tournament->refresh()->status);
    }

    public function test_a_submitted_tournament_can_still_be_changed(): void
    {
        $this->tournament(status: TournamentStatus::Submitted);

        Livewire::test(EditTournament::class, ['record' => $this->tournament->id])
            ->fillForm(['name' => 'Novi naziv'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Novi naziv', $this->tournament->refresh()->name);
    }

    public function test_the_admin_cannot_skip_the_check_of_the_delegate(): void
    {
        $this->tournament(status: TournamentStatus::InProgress);

        Livewire::test(EditTournament::class, ['record' => $this->tournament->id])
            ->fillForm(['status' => TournamentStatus::Submitted->value])
            ->call('save')
            ->assertHasFormErrors(['status']);

        $this->assertSame(TournamentStatus::InProgress, $this->tournament->refresh()->status);
    }

    public function test_the_charity_amount_is_not_asked_for_a_new_tournament(): void
    {
        Livewire::test(CreateTournament::class)
            ->assertFormFieldIsVisible('entry_fee')
            ->assertFormFieldIsHidden('format')
            ->assertFormFieldIsHidden('charity_amount');
    }
}
