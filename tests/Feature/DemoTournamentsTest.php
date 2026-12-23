<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Player;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DemoTournamentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_created_again_from_the_beginning_and_deleted(): void
    {
        $this->travelTo('2027-06-01'); // two demo tournaments are still to come
        $team = Team::create(['name' => 'Prava ekipa']);

        $this->artisan('demo:tournaments')->assertSuccessful();
        $this->artisan('demo:tournaments')->assertSuccessful();

        $this->assertSame(1, User::count());
        $this->assertSame(6, Tournament::count());
        $this->assertSame(77, Player::count());
        $this->assertSame(6, Charge::count()); // the 11th player, at every tournament
        $this->assertSame([10, 8, 8, 8, 8, 8], Tournament::orderBy('ordinal')->withCount('registrations')->pluck('registrations_count')->all());

        $this->get(route('home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('live', 2)
            ->has('upcoming', 2)
            ->has('last.matches', 2)
            ->has('league.table', 8)
            ->has('league.scorers'));

        $this->artisan('demo:tournaments', ['--delete' => true])->assertSuccessful();

        $this->assertSame(0, User::count() + Tournament::count() + Player::count() + Charge::count());
        $this->assertSame([$team->id], Team::pluck('id')->all());
    }
}
