<?php

namespace Tests\Feature\Delegate;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Enums\UserRole;
use App\League\KnockoutDraw;
use App\League\MatchSheet;
use App\League\TopScorers;
use App\Models\Card;
use App\Models\Charge;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Season;
use App\Models\TournamentPlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, sections 6, 8 and 11.
 */
class MatchesTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private GameMatch $match;

    protected function setUp(): void
    {
        parent::setUp();

        $delegate = User::factory()->create();
        $this->actingAs($delegate);
        $this->tournament(status: TournamentStatus::Planned);
        $this->tournament->update(['delegate_id' => $delegate->id]);
        $this->entry('Tržac');
        $this->entry('Gata');
        (new KnockoutDraw($this->tournament))->drawManual([[$this->entries['Tržac']->id, $this->entries['Gata']->id]]);
        $this->match = GameMatch::firstOrFail();

        foreach (['Tržac', 'Gata'] as $team) {
            foreach (['Prvi', 'Drugi', 'Treći'] as $name) {
                $this->player($name, $team);
            }
        }
    }

    private function player(string $lastName, string $entry = 'Tržac'): Player
    {
        $player = Player::create(['first_name' => 'Test', 'last_name' => $lastName]);
        TournamentPlayer::create(['tournament_team_id' => $this->entries[$entry]->id, 'player_id' => $player->id]);

        return $player;
    }

    /** @param  array<string, mixed>  $data */
    private function send(string $action, array $data = []): void
    {
        $this->post(route("delegate.matches.{$action}", [$this->tournament, $this->match]), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->match->refresh();
    }

    private function goal(int $seen, string $entry = 'Tržac', ?Player $player = null, bool $own = false): void
    {
        $this->send('goal', ['entry_id' => $this->entries[$entry]->id, 'player_id' => $player?->id, 'own_goal' => $own, 'seen' => $seen]);
    }

    private function card(int $seen, Player $player, string $type = 'yellow'): void
    {
        $this->send('card', ['entry_id' => $this->entries['Tržac']->id, 'player_id' => $player->id, 'type' => $type, 'seen' => $seen]);
    }

    public function test_goals_make_the_score_and_the_result(): void
    {
        $dizdar = $this->player('Dizdar');

        $this->send('start');
        $this->goal(0, player: $dizdar);
        $this->goal(1, player: $dizdar);
        $this->goal(2, 'Gata', own: true);
        $this->goal(3);
        $this->send('finish', ['seen' => 4]);

        $this->assertSame(MatchStatus::Finished, $this->match->status);
        $this->assertSame([3, 1], [$this->match->home_score, $this->match->away_score]);
        $this->assertSame($this->entries['Tržac']->id, $this->match->winner_entry_id);
    }

    public function test_the_first_entry_starts_the_match(): void
    {
        $this->goal(0);

        $this->assertSame(MatchStatus::InProgress, $this->match->status);
    }

    public function test_the_same_entry_sent_twice_counts_once(): void
    {
        $this->goal(0);
        $this->goal(0);

        $this->assertSame(1, Goal::count());
    }

    public function test_undo_removes_the_last_goal_or_card(): void
    {
        $dizdar = $this->player('Dizdar');
        $this->goal(0, player: $dizdar);
        $this->card(1, $dizdar);

        $this->send('undo', ['seen' => 2]);
        $this->assertSame([1, 0], [Goal::count(), Card::count()]);

        $this->send('undo', ['seen' => 1]);
        $this->assertSame(0, Goal::count());
    }

    public function test_the_second_yellow_is_a_red_card(): void
    {
        $hadzic = $this->player('Hadžić');
        $this->card(0, $hadzic);
        $this->card(1, $hadzic);
        // Already sent off: no more cards.
        $this->card(2, $hadzic, 'red');

        $this->assertSame(2, Card::count());
        $this->get(route('delegate.matches.show', [$this->tournament, $this->match]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('delegate/matches/index')
                ->where('selected.home.players', fn ($players): bool => collect($players)
                    ->contains(fn (array $player): bool => $player['id'] === $hadzic->id && $player['yellow'] && $player['red'])));
    }

    public function test_a_player_who_was_sent_off_cannot_score(): void
    {
        $direct = $this->player('Hadžić');
        $twoYellows = $this->player('Mujić');
        $this->card(0, $direct, 'red');
        $this->card(1, $twoYellows);
        $this->card(2, $twoYellows);

        $this->goal(3, player: $direct);
        $this->goal(3, player: $twoYellows);

        $this->assertSame(0, Goal::count());
    }

    public function test_a_match_needs_three_players_in_each_team(): void
    {
        TournamentPlayer::where('tournament_team_id', $this->entries['Gata']->id)->firstOrFail()->delete();

        $this->send('start');
        $this->goal(0);
        $this->send('finish', ['seen' => 0, 'home_penalties' => 2, 'away_penalties' => 3]);
        $this->assertSame(MatchStatus::Scheduled, $this->match->status);
        $this->get(route('delegate.matches.show', [$this->tournament, $this->match]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selected.problem', fn (?string $problem): bool => str_contains((string) $problem, 'Gata')));

        $this->player('Četvrti', 'Gata');
        $this->send('start');
        $this->assertSame(MatchStatus::InProgress, $this->match->status);
    }

    public function test_only_one_match_is_on_the_pitch(): void
    {
        $other = $this->anotherMatch(50);
        $this->send('start');

        $this->post(route('delegate.matches.start', [$this->tournament, $other]));

        $this->assertSame(MatchStatus::Scheduled, $other->refresh()->status);
    }

    /** Another match of the same two teams. */
    private function anotherMatch(int $number, MatchStatus $status = MatchStatus::Scheduled): GameMatch
    {
        $match = $this->match->replicate()->fill(['match_no' => $number, 'status' => $status]);
        $match->save();

        return $match;
    }

    public function test_a_red_card_must_be_paid_before_the_team_plays_again(): void
    {
        $hadzic = $this->player('Hadžić');
        $this->goal(0);
        $this->card(1, $hadzic, 'red');
        $this->assertSame([30.0, $hadzic->id], [(float) Charge::firstOrFail()->amount, Charge::firstOrFail()->player_id]);
        $this->send('finish', ['seen' => 2]);

        $this->match = $this->anotherMatch(50);
        $this->send('start');
        $this->assertSame(MatchStatus::Scheduled, $this->match->status);

        $this->send('fine', ['charge_id' => Charge::firstOrFail()->id]);
        $this->assertSame(ChargeStatus::Paid, Charge::firstOrFail()->status);
        $this->assertSame(auth()->id(), Charge::firstOrFail()->received_by);

        $this->send('start');
        $this->assertSame(MatchStatus::InProgress, $this->match->status);
        $this->goal(0, player: $hadzic);
        $this->assertSame(2, Goal::count());
    }

    public function test_two_yellows_are_fined_and_undo_takes_the_fine_back(): void
    {
        $hadzic = $this->player('Hadžić');
        $this->card(0, $hadzic);
        $this->assertSame(0, Charge::count());
        $this->card(1, $hadzic);
        $this->assertSame(1, Charge::count());

        $this->send('undo', ['seen' => 2]);
        $this->assertSame(0, Charge::count());
    }

    public function test_the_third_yellow_means_one_match_out(): void
    {
        $hadzic = $this->player('Hadžić');
        $this->match->update(['match_no' => 50]);

        foreach ([2, 3, 4] as $number) {
            Card::create([
                'match_id' => $this->anotherMatch($number, MatchStatus::Finished)->id,
                'team_id' => $this->entries['Tržac']->team_id,
                'player_id' => $hadzic->id,
                'type' => 'yellow',
                'entry_no' => 1,
            ]);
        }

        $this->goal(0, player: $hadzic);
        $this->assertSame(0, Goal::count());

        // One more match in between: he sat it out and may play again.
        $this->anotherMatch(5, MatchStatus::Finished);
        $this->goal(0, player: $hadzic);
        $this->assertSame(1, Goal::count());
    }

    public function test_a_draw_needs_penalties(): void
    {
        $this->send('finish', ['seen' => 0]);
        $this->assertNotSame(MatchStatus::Finished, $this->match->status);

        $this->send('finish', ['seen' => 0, 'home_penalties' => 2, 'away_penalties' => 3]);
        $this->assertSame(MatchStatus::Finished, $this->match->status);
        $this->assertSame($this->entries['Gata']->id, $this->match->winner_entry_id);
    }

    public function test_a_player_cannot_change_teams_once_his_team_has_played(): void
    {
        $row = TournamentPlayer::where('tournament_team_id', $this->entries['Tržac']->id)->firstOrFail();
        $url = route('delegate.players.destroy', [$this->tournament, $this->entries['Tržac'], $row]);
        $this->goal(0);
        $this->send('finish', ['seen' => 1]);

        $this->delete($url);
        $this->assertModelExists($row);
        $this->get(route('delegate.teams.show', [$this->tournament, $this->entries['Tržac']]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('selected.canRemovePlayers', false));

        // Put on the list by mistake: an admin takes him out.
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->delete($url);
        $this->assertModelMissing($row);
    }

    public function test_a_team_that_did_not_come_needs_players_before_its_match_can_be_played(): void
    {
        TournamentPlayer::where('tournament_team_id', $this->entries['Gata']->id)->delete();
        $this->notPlayed('no_show', 'Gata');
        $this->send('reopen');

        $this->send('finish', ['seen' => 0, 'home_penalties' => 2, 'away_penalties' => 3]);
        $this->assertSame(MatchStatus::Scheduled, $this->match->status);
        $this->assertNull($this->match->home_score);
    }

    public function test_an_absence_is_not_a_way_around_an_unpaid_red_card(): void
    {
        $this->card(0, $this->player('Hadžić'), 'red');
        $this->goal(1);
        $this->send('finish', ['seen' => 2]);

        $this->match = $this->anotherMatch(50);
        $this->notPlayed('no_show', 'Tržac');
        $this->send('reopen');
        $this->send('finish', ['seen' => 0, 'home_penalties' => 3, 'away_penalties' => 2]);

        $this->assertSame(MatchStatus::Scheduled, $this->match->status);
    }

    public function test_players_stay_on_the_list_of_a_team_that_gave_the_match_up(): void
    {
        $row = TournamentPlayer::where('tournament_team_id', $this->entries['Tržac']->id)->firstOrFail();
        $this->goal(0, 'Gata');
        $this->notPlayed('forfeit', 'Tržac');

        $this->delete(route('delegate.players.destroy', [$this->tournament, $this->entries['Tržac'], $row]));

        $this->assertModelExists($row);
    }

    public function test_a_finished_match_can_be_fixed(): void
    {
        $this->goal(0);
        $this->send('finish', ['seen' => 1]);
        $this->goal(1);
        $this->assertSame(1, Goal::count());

        $this->send('reopen');
        $this->goal(1, 'Gata');
        $this->goal(2, 'Gata');
        $this->send('finish', ['seen' => 3]);

        $this->assertSame([1, 2], [$this->match->home_score, $this->match->away_score]);
    }

    public function test_details_can_be_fixed_when_the_next_round_is_drawn_but_not_the_winner(): void
    {
        $wrong = $this->player('Pogrešan');
        $right = $this->player('Pravi');
        $this->goal(0, player: $wrong);
        $this->goal(1, player: $right);
        $this->send('finish', ['seen' => 2]);

        // The match of this test is the final, so make it an ordinary first round.
        $this->match->update(['stage' => MatchStage::Knockout]);
        $this->matchNo = $this->match->match_no;
        $this->win('Tržac', 'Gata', 2, MatchStage::Final);

        $this->send('reopen');
        $this->assertSame(MatchStatus::InProgress, $this->match->status);
        $this->get(route('delegate.matches.show', [$this->tournament, $this->match]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selected.correction', 'Ispravljaš završenu utakmicu. Pobjednik ostaje Tržac.')
                ->where('matches.0.correcting', true)
                ->has('selected.entries', 2));

        // The goal of the wrong player, although it is not the last one.
        $this->send('remove', ['kind' => 'goal', 'id' => Goal::where('player_id', $wrong->id)->firstOrFail()->id]);
        $this->goal(2, 'Gata');
        $this->goal(3, 'Gata');
        // Guests see the old result meanwhile, without the scorers that are being changed.
        $this->get(route('tournaments.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('matches.0.status', 'finished')
                ->where('matches.0.score', [2, 0])
                ->where('matches.0.home.goals', [])
                ->where('matches.0.away.goals', [])
                ->has('scorers', 0));

        $this->send('finish', ['seen' => 4]); // 1:2, but Tržac has played the next round
        $this->assertSame(MatchStatus::InProgress, $this->match->status);

        $this->send('undo', ['seen' => 4]);
        $this->goal(3, player: $right);
        $this->send('finish', ['seen' => 4]);
        $this->assertSame(MatchStatus::Finished, $this->match->status);
        $this->assertSame([2, 1], [$this->match->home_score, $this->match->away_score]);
    }

    public function test_a_red_card_can_be_taken_out_with_its_fine(): void
    {
        $player = $this->player('Alić');
        $this->card(0, $player, 'red');
        $this->goal(1);
        $this->assertSame(1, Charge::count());

        $this->send('remove', ['kind' => 'card', 'id' => Card::firstOrFail()->id]);
        $this->assertSame([0, 0, 1], [Card::count(), Charge::count(), Goal::count()]);
    }

    public function test_only_players_from_the_list_can_score(): void
    {
        $this->goal(0, 'Tržac', $this->player('Alić', 'Gata'));

        $this->assertSame(0, Goal::count());
        // The refused goal did not start the match either.
        $this->assertSame(MatchStatus::Scheduled, $this->match->status);
    }

    private function notPlayed(string $reason, string $entry): void
    {
        $this->send('not-played', ['reason' => $reason, 'entry_id' => $this->entries[$entry]->id]);
    }

    public function test_a_team_that_did_not_come_loses_and_is_fined(): void
    {
        $this->notPlayed('no_show', 'Gata');

        $this->assertSame([3, 0], [$this->match->home_score, $this->match->away_score]);
        $this->assertSame($this->entries['Tržac']->id, $this->match->winner_entry_id);
        $this->assertSame(50.0, (float) Charge::sum('amount'));

        $this->send('reopen');
        $this->assertSame(0, Charge::count());
    }

    public function test_a_team_that_gives_the_match_up_is_not_fined(): void
    {
        $this->goal(0, 'Gata');
        $this->notPlayed('no_show', 'Gata'); // it is here: it has a goal
        $this->assertSame(MatchStatus::InProgress, $this->match->status);

        $this->notPlayed('forfeit', 'Gata');

        $this->assertSame([3, 0], [$this->match->home_score, $this->match->away_score]);
        $this->assertSame(0, Charge::count());
    }

    public function test_a_better_result_stays_when_the_match_is_stopped(): void
    {
        foreach (range(0, 5) as $seen) {
            $this->goal($seen);
        }
        $this->goal(6, 'Gata');
        $this->notPlayed('forfeit', 'Gata');

        $this->assertSame([6, 1], [$this->match->home_score, $this->match->away_score]);
        $this->assertFalse($this->match->isForfeit());
        $this->assertSame($this->entries['Tržac']->id, $this->match->winner_entry_id);
    }

    public function test_the_better_team_still_loses_three_nil_when_it_gives_up(): void
    {
        foreach (range(0, 4) as $seen) {
            $this->goal($seen);
        }
        $this->notPlayed('forfeit', 'Tržac');

        $this->assertSame([0, 3], [$this->match->home_score, $this->match->away_score]);
        $this->assertTrue($this->match->isForfeit());
    }

    public function test_a_team_that_did_not_come_plays_the_next_tournament_only_when_it_pays(): void
    {
        $fine = Charge::create([
            'season_id' => $this->tournament->season_id,
            'team_id' => $this->entries['Gata']->team_id,
            'type' => ChargeType::NoShow,
            'amount' => 50,
            'status' => ChargeStatus::Unpaid,
        ]);

        // Made at this very tournament it stops nobody.
        $fine->update(['tournament_id' => $this->tournament->id]);
        $this->assertNull(MatchSheet::startProblem($this->match));

        $here = $this->tournament;
        $this->tournament(status: TournamentStatus::Approved);
        $fine->update(['tournament_id' => $this->tournament->id]);
        $this->tournament = $here;

        $this->assertStringContainsString('Gata', (string) MatchSheet::startProblem($this->match));

        $this->send('fine', ['charge_id' => $fine->id]);
        $this->assertNull(MatchSheet::startProblem($this->match));
        $this->assertSame(ChargeStatus::Paid, $fine->refresh()->status);
    }

    public function test_a_team_that_won_without_playing_and_then_left_is_not_fined(): void
    {
        $next = $this->anotherMatch(50);
        $this->notPlayed('forfeit', 'Gata');

        $this->match = $next;
        $this->notPlayed('no_show', 'Tržac');

        $this->assertSame($this->entries['Gata']->id, $this->match->winner_entry_id);
        $this->assertSame(0, Charge::count());
    }

    public function test_the_delegate_changes_the_order(): void
    {
        $first = $this->match;
        $second = $this->anotherMatch(50);

        $this->send('move', ['direction' => 'down']);

        $this->assertSame([50, 1], [$first->refresh()->match_no, $second->refresh()->match_no]);
    }

    public function test_goals_without_a_scorer_stay_out_of_the_scorers_list(): void
    {
        $dizdar = $this->player('Dizdar');
        $this->goal(0, player: $dizdar);
        $this->goal(1);
        $this->goal(2, own: true);
        $this->send('finish', ['seen' => 3]);
        $this->tournament->refresh()->update(['status' => TournamentStatus::Submitted]);
        $this->approve();

        $rows = (new TopScorers(Season::firstOrFail()))->rows();
        $this->assertSame([[$dizdar->id, 1]], $rows->map(fn ($row): array => [$row->player->id, $row->goals])->all());
    }

    public function test_the_list_shows_the_order_and_the_score(): void
    {
        $this->goal(0);

        $this->get(route('delegate.matches.index', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('matches', 1)
                ->where('matches.0.status', 'on_pitch')
                ->where('matches.0.score', [1, 0])
                ->where('selected', null));
    }

    public function test_another_tournament_and_another_delegate_are_refused(): void
    {
        $first = $this->tournament;
        $this->tournament(status: TournamentStatus::InProgress);
        $this->tournament->update(['delegate_id' => $first->delegate_id]);
        $this->get(route('delegate.matches.show', [$this->tournament, $this->match]))->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->post(route('delegate.matches.start', [$first, $this->match]))->assertForbidden();
    }
}
