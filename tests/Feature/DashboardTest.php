<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_a_delegate_goes_to_his_tournaments(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('delegate.tournaments.index'));
    }

    public function test_an_admin_goes_to_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->get(route('dashboard'))
            ->assertRedirect('/admin');
    }

    public function test_the_admin_panel_uses_the_common_login_page(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
        $this->get('/admin/login')->assertRedirect('/login');
    }

    public function test_an_admin_returns_to_the_admin_page_he_opened_before_signing_in(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->get('/admin/tournaments')->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/admin/tournaments');
    }

    public function test_a_delegate_cannot_open_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }
}
