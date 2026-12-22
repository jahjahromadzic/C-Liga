<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Player;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoTournamentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_created_again_from_the_beginning_and_deleted(): void
    {
        $team = Team::create(['name' => 'Prava ekipa']);

        $this->artisan('demo:tournaments')->assertSuccessful();
        $this->artisan('demo:tournaments')->assertSuccessful();

        $this->assertSame(1, User::count());
        $this->assertSame(2, Tournament::count());
        $this->assertSame(77, Player::count());
        $this->assertSame(2, Charge::count()); // the 11th player, at both tournaments
        $this->assertSame([10, 8], Tournament::orderBy('ordinal')->withCount('registrations')->pluck('registrations_count')->all());

        $this->artisan('demo:tournaments', ['--delete' => true])->assertSuccessful();

        $this->assertSame(0, User::count() + Tournament::count() + Player::count() + Charge::count());
        $this->assertSame([$team->id], Team::pluck('id')->all());
    }
}
