<?php

namespace Tests\Feature\Delegate;

use App\Enums\ChargeStatus;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\League\KnockoutDraw;
use App\Models\Charge;
use App\Models\Player;
use App\Models\Team;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, sections 5 and 12.
 */
class TeamsAndPlayersTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private User $delegate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->delegate = User::factory()->create();
        $this->actingAs($this->delegate);
        $this->newTournament();
    }

    private function newTournament(string $date = '2027-06-11'): void
    {
        $this->tournament(TournamentType::Regular, status: TournamentStatus::Planned);
        $this->tournament->update(['delegate_id' => $this->delegate->id, 'starts_on' => $date, 'ends_on' => $date]);
    }

    /** @return array{int, int} route parameters of a team */
    private function params(string $entry): array
    {
        return [$this->tournament->id, $this->entries[$entry]->id];
    }

    private function player(string $lastName): Player
    {
        return Player::create(['first_name' => 'Test', 'last_name' => $lastName]);
    }

    private function addPlayers(string $entry, int $count): void
    {
        foreach (range(1, $count) as $n) {
            $this->post(route('delegate.players.store', $this->params($entry)), ['first_name' => 'Test', 'last_name' => "Igrač {$n}"]);
        }
    }

    public function test_a_new_team_is_added_by_the_delegate(): void
    {
        $this->post(route('delegate.teams.store', $this->tournament), ['name' => '  Boss   Star ']);

        $entry = TournamentTeam::firstOrFail();
        $this->assertSame('Boss Star', $entry->team?->name);
        $this->assertSame($this->delegate->id, $entry->team->created_by);
    }

    public function test_a_known_team_is_reused_and_cannot_be_added_twice(): void
    {
        Team::create(['name' => 'Boss Star']);

        $this->post(route('delegate.teams.store', $this->tournament), ['name' => 'boss star']);
        $this->post(route('delegate.teams.store', $this->tournament), ['name' => 'BOSS STAR']);

        $this->assertSame(1, Team::count());
        $this->assertSame(1, TournamentTeam::count());
    }

    /** @param  array<string, mixed>  $answer */
    private function addTeam(string $name, array $answer = []): TestResponse
    {
        return $this->post(route('delegate.teams.store', $this->tournament), ['name' => $name, ...$answer]);
    }

    public function test_a_sponsor_in_the_name_is_only_for_this_tournament(): void
    {
        $this->addTeam('Boss Star & Autoservis ASKO');

        $entry = TournamentTeam::firstOrFail();
        $this->assertSame('Boss Star', $entry->team?->name);
        $this->assertSame('Boss Star & Autoservis ASKO', $entry->displayName());

        // Another tournament, another sponsor: he is asked, and it stays one team.
        $this->newTournament('2027-07-01');
        $this->addTeam('Boss Star & Autoservis Jašić')->assertSessionHasErrors('similar');
        $this->assertSame(1, TournamentTeam::count());

        $this->addTeam('Boss Star & Autoservis Jašić', ['team_id' => $entry->team_id]);
        $this->assertSame(1, Team::count());
        $this->assertSame('Boss Star & Autoservis Jašić', TournamentTeam::query()->latest('id')->firstOrFail()->displayName());
    }

    public function test_a_typing_error_is_not_a_new_team_or_a_new_name(): void
    {
        $team = Team::create(['name' => 'Kebab Kakadu']);

        $this->addTeam('Kekaba Kakadu')->assertSessionHasErrors('similar');
        $this->addTeam('Kekaba Kakadu', ['team_id' => $team->id]);

        $this->assertSame('Kebab Kakadu', TournamentTeam::firstOrFail()->displayName());
    }

    public function test_a_similar_name_may_be_another_team(): void
    {
        Team::create(['name' => 'Kudići']);

        $this->addTeam('Kudići HURA')->assertSessionHasErrors('similar');
        $this->addTeam('Kudići HURA', ['another_team' => true]);

        $this->assertSame(2, Team::count());
        $this->assertSame('Kudići HURA', TournamentTeam::firstOrFail()->team?->name);
    }

    public function test_a_sponsor_can_be_added_after_the_draw_but_not_changed_and_is_offered_next_time(): void
    {
        $this->entry('Boss Star');
        $this->entry('Gata');
        (new KnockoutDraw($this->tournament))->drawRandom();
        $entry = $this->entries['Boss Star'];

        $this->patch(route('delegate.teams.update', $this->params('Boss Star')), ['sponsor' => '& Autoservis  ASKO']);
        $this->patch(route('delegate.teams.update', $this->params('Boss Star')), ['sponsor' => 'Autoservis Jašić']);
        $this->patch(route('delegate.teams.update', $this->params('Boss Star')), ['sponsor' => null]);
        $this->assertSame('Boss Star & Autoservis ASKO', $entry->refresh()->displayName());
        $this->assertSame('Boss Star', $entry->team?->name);

        $this->newTournament('2027-07-01');
        $this->entry('Boss Star');
        $this->get(route('delegate.teams.show', $this->params('Boss Star')))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selected.name', 'Boss Star')
                ->where('selected.sponsor', null)
                ->where('selected.lastSponsor', 'Autoservis ASKO'));
    }

    public function test_at_the_finale_a_team_uses_only_a_name_from_the_season(): void
    {
        $this->entry('Boss Star');
        $this->entries['Boss Star']->update(['sponsor' => 'Autoservis ASKO']);

        $this->tournament(TournamentType::Finals, status: TournamentStatus::Planned);
        $this->tournament->update(['delegate_id' => $this->delegate->id]);
        $this->entry('Boss Star');
        $sponsor = function (string $name): ?string {
            $this->patch(route('delegate.teams.update', $this->params('Boss Star')), ['sponsor' => $name]);

            return $this->entries['Boss Star']->refresh()->sponsor;
        };

        $this->assertNull($sponsor('Novi Sponzor'));
        $this->assertSame('Autoservis ASKO', $sponsor('Autoservis ASKO'));
    }

    public function test_teams_of_the_finale_are_not_entered_by_hand(): void
    {
        $this->tournament(TournamentType::Finals, status: TournamentStatus::Planned);
        $this->tournament->update(['delegate_id' => $this->delegate->id]);
        $this->entry('A');

        $this->post(route('delegate.teams.store', $this->tournament), ['name' => 'B']);
        $this->delete(route('delegate.teams.destroy', $this->params('A')));

        $this->assertSame(['A'], $this->tournament->registrations()->with('team')->get()->pluck('team.name')->all());
    }

    public function test_teams_are_fixed_after_the_draw_but_players_are_not(): void
    {
        $this->entry('A');
        $this->entry('B');
        (new KnockoutDraw($this->tournament))->drawRandom();

        $this->post(route('delegate.teams.store', $this->tournament), ['name' => 'C']);
        $this->delete(route('delegate.teams.destroy', $this->params('A')));
        $this->assertSame(2, TournamentTeam::count());

        $this->addPlayers('A', 1);
        $this->assertSame(1, TournamentPlayer::count());
    }

    public function test_players_over_the_free_limit_owe_a_fee_and_the_list_stops_at_the_maximum(): void
    {
        $this->entry('A');
        $this->addPlayers('A', 14);

        $rows = $this->entries['A']->players()->orderBy('id')->get();
        $this->assertCount(13, $rows);
        $this->assertSame(3, $rows->where('is_paid_extra', true)->count());
        $this->assertFalse($rows[9]->is_paid_extra);
        $this->assertTrue($rows[10]->is_paid_extra);
        $this->assertSame([50.0, 50.0, 50.0], Charge::all()->map(fn (Charge $charge): float => (float) $charge->amount)->all());
    }

    public function test_the_fee_moves_when_a_player_is_removed_but_a_paid_fee_stays(): void
    {
        $this->entry('A');
        $this->addPlayers('A', 12);
        $rows = $this->entries['A']->players()->orderBy('id')->get();
        Charge::where('player_id', $rows[11]->player_id)->update(['status' => ChargeStatus::Paid]);

        // The 1st player goes: the 11th becomes free, the 12th is now the 11th and still over the limit.
        $this->delete(route('delegate.players.destroy', [...$this->params('A'), $rows[0]->id]));

        $this->assertFalse($rows[10]->refresh()->is_paid_extra);
        $this->assertSame([$rows[11]->player_id], Charge::pluck('player_id')->all());

        $this->delete(route('delegate.players.destroy', [...$this->params('A'), $rows[11]->id]));
        $this->assertSame(1, Charge::count());
    }

    public function test_a_player_can_be_on_one_team_only(): void
    {
        $this->entry('A');
        $this->entry('B');
        $player = $this->player('Begić');

        $this->post(route('delegate.players.store', $this->params('A')), ['player_id' => $player->id]);
        $this->post(route('delegate.players.store', $this->params('B')), ['player_id' => $player->id]);

        $this->assertSame([$this->entries['A']->id], TournamentPlayer::pluck('tournament_team_id')->all());
    }

    public function test_the_delegate_decides_whether_a_player_with_the_same_name_is_the_same_person(): void
    {
        $this->entry('A');
        $known = Player::create(['first_name' => 'Amar', 'last_name' => 'Begić']);
        TournamentPlayer::create(['tournament_team_id' => $this->entries['A']->id, 'player_id' => $known->id]);

        $this->newTournament('2027-07-01');
        $this->entry('B');
        $page = route('delegate.teams.show', $this->params('B'));
        $new = ['first_name' => 'begic', 'last_name' => 'AMAR'];

        // Nothing is saved yet: he sees who already has this name and for whom he played.
        $this->from($page)->post(route('delegate.players.store', $this->params('B')), $new)
            ->assertRedirect($page)
            ->assertSessionHasErrors('same_name');
        $this->assertSame(1, Player::count());
        $this->get($page)->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('sameName', [['id' => $known->id, 'name' => 'Begić Amar', 'teams' => ['A'], 'takenBy' => null]]));
        $this->get($page)->assertInertia(fn (AssertableInertia $inertia) => $inertia->has('sameName', 0));

        // Another person with the same name.
        $this->post(route('delegate.players.store', $this->params('B')), ['first_name' => 'Amar', 'last_name' => 'Begić', 'another_person' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Player::count());
    }

    public function test_shirt_numbers_are_unique_in_a_team(): void
    {
        $this->entry('A');
        $this->addPlayers('A', 2);
        [$first, $second] = $this->entries['A']->players()->orderBy('id')->get()->all();

        $this->patch(route('delegate.players.update', [...$this->params('A'), $first->id]), ['number' => 7]);
        $this->patch(route('delegate.players.update', [...$this->params('A'), $second->id]), ['number' => 7]);

        $this->assertSame(7, $first->refresh()->shirt_number);
        $this->assertNull($second->refresh()->shirt_number);
    }

    public function test_the_list_is_copied_from_the_latest_tournament(): void
    {
        $this->entry('A');
        $this->addPlayers('A', 3);
        $names = Player::orderBy('id')->pluck('id')->all();

        $this->newTournament('2027-07-01');
        $this->entry('A');
        $this->entry('B');
        // One of them plays for B this time.
        $this->post(route('delegate.players.store', $this->params('B')), ['player_id' => $names[1]]);

        $this->post(route('delegate.players.copy', $this->params('A')));

        $this->assertSame([$names[0], $names[2]], $this->entries['A']->players()->orderBy('id')->pluck('player_id')->all());
    }

    public function test_search_finds_known_players_by_any_part_of_the_name(): void
    {
        $this->entry('A');
        $this->player('Begić');
        $this->player('Dizdar');

        foreach (['beg', 'test beg', 'Begić Test'] as $search) {
            $this->get(route('delegate.teams.show', [...$this->params('A'), 'q' => $search]))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('delegate/teams/index')
                    ->has('playerMatches', 1)
                    ->where('playerMatches.0.name', 'Begić Test'));
        }
    }

    public function test_another_delegate_cannot_change_anything(): void
    {
        $this->entry('A');
        $this->actingAs(User::factory()->create());

        $this->get(route('delegate.teams.index', $this->tournament))->assertForbidden();
        $this->post(route('delegate.teams.store', $this->tournament), ['name' => 'B'])->assertForbidden();
        $this->post(route('delegate.players.store', $this->params('A')), ['first_name' => 'X', 'last_name' => 'Y'])->assertForbidden();
    }

    public function test_a_team_of_another_tournament_is_not_found(): void
    {
        $this->entry('A');
        $other = $this->entries['A'];
        $this->newTournament();

        $this->get(route('delegate.teams.show', [$this->tournament, $other]))->assertNotFound();
    }
}
