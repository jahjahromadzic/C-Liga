<?php

namespace Tests\Feature\Guest;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\SeasonStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Season;
use App\Models\TournamentPlayer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * Public pages, without signing in. Rules: docs/LEAGUE_RULES.md, section 8.
 */
class GuestPagesTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private function scorer(string $team, GameMatch $match, string $lastName = 'Šarić', int $goals = 1): Player
    {
        $player = Player::firstOrCreate(['first_name' => 'Amar', 'last_name' => $lastName]);
        TournamentPlayer::firstOrCreate(['tournament_team_id' => $this->entries[$team]->id, 'player_id' => $player->id]);

        for ($i = 1; $i <= $goals; $i++) {
            Goal::create([
                'match_id' => $match->id,
                'player_id' => $player->id,
                'team_id' => $this->entries[$team]->team_id,
                'entry_no' => (int) $match->goals()->max('entry_no') + 1,
            ]);
        }

        return $player;
    }

    /** Round 1 with one finished match, one on the pitch and one waiting. */
    private function liveTournament(): GameMatch
    {
        $this->tournament(status: TournamentStatus::InProgress);
        foreach (['Tržac', 'Gata', 'Pivnice', 'Rujnica', 'Skokovi', 'Konjodor'] as $name) {
            $this->entry($name);
        }

        $this->scorer('Tržac', $this->win('Tržac', 'Gata', 1), goals: 2);
        $onPitch = $this->win('Pivnice', 'Rujnica', 1);
        $onPitch->update(['status' => MatchStatus::InProgress, 'winner_entry_id' => null]);
        $this->win('Skokovi', 'Konjodor', 1)->update(['status' => MatchStatus::Scheduled, 'winner_entry_id' => null]);

        return $onPitch;
    }

    public function test_every_page_opens_without_any_data(): void
    {
        foreach (['home', 'tournaments.index', 'league.table', 'league.scorers', 'league.teams'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_the_score_is_hidden_until_the_match_is_finished(): void
    {
        $onPitch = $this->liveTournament();
        $this->scorer('Pivnice', $onPitch, 'Tajni');

        $this->get(route('tournaments.show', $this->tournament))
            ->assertOk()
            ->assertDontSee('Tajni')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('guest/tournaments/show', false)
                ->where('tournament.status', 'live')
                ->where('matches.0.score', [2, 1])
                ->where('matches.0.home.goals', ['Amar Šarić 2'])
                ->where('matches.1.status', 'on_pitch')
                ->where('matches.1.score', null)
                ->where('matches.1.home.goals', [])
                ->where('matches.2.status', 'next')
                ->has('scorers', 1)
                ->where('scorers.0.goals', 2)
                ->has('teams', 6));

        $this->get(route('home'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('guest/home', false)
                ->has('live', 1)
                ->where('live.0.matches.1.score', null)
                ->where('last', null));
    }

    public function test_guests_never_see_phone_numbers(): void
    {
        $this->liveTournament();
        $this->tournament->update(['organizer_name' => 'FC Konjodor', 'organizer_phone' => '061 123 456']);
        $this->entries['Gata']->team()->firstOrFail()->update(['representative_phone' => '061 765 432']);

        $this->get(route('tournaments.show', $this->tournament))
            ->assertSee('FC Konjodor')
            ->assertDontSee('061 123 456')
            ->assertDontSee('061 765 432');
    }

    public function test_a_forfeit_has_no_scorers(): void
    {
        $this->liveTournament();
        GameMatch::query()->where('status', MatchStatus::Finished)->update(['result_type' => MatchResultType::Forfeit]);

        $this->get(route('tournaments.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('matches.0.forfeit', true)
                ->where('matches.0.home.goals', [])
                ->has('scorers', 0));
    }

    public function test_rounds_are_named_by_the_number_of_teams(): void
    {
        $this->tournament(status: TournamentStatus::InProgress);
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $name) {
            $this->entry($name);
        }
        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);
        $this->win('E', 'F', 1);
        $this->bye('G', 1);
        $this->win('A', 'C', 2);
        $this->win('E', 'G', 2);
        $this->win('A', 'E', 3, MatchStage::Final);

        $this->get(route('tournaments.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('matches.0.label', '1. krug')
                ->where('matches.3.label', 'Polufinale')
                ->where('matches.5.label', 'Finale')
                ->where('byes', [['label' => '1. krug', 'name' => 'G']]));
    }

    public function test_four_teams_from_the_groups_play_the_semi_finals(): void
    {
        $this->tournament(format: TournamentFormat::GroupsKnockout, status: TournamentStatus::InProgress);
        $this->tournament->groups()->create(['name' => 'A', 'advance_count' => 4]);
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->entry($name);
        }
        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);

        $this->get(route('tournaments.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('matches.0.label', 'Polufinale'));
    }

    public function test_the_league_pages_change_when_a_tournament_is_approved(): void
    {
        $this->tournament();
        $this->entry('Tržac');
        $this->entry('Gata');
        $this->scorer('Tržac', $this->win('Tržac', 'Gata', 1, MatchStage::Final));

        $this->get(route('league.table'))->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 0));

        $this->approve();

        $this->get(route('league.table'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rows', 2)
            ->where('rows.0.name', 'Tržac')
            ->where('rows.0.finals', true));
        $this->get(route('league.scorers'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows.0.name', 'Amar Šarić')
            ->where('rows.0.team', null));
        $this->get(route('league.teams'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows.1.name', 'Tržac')
            ->where('rows.1.rank', 1));
        $this->get(route('tournaments.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tournaments.0.status', 'finished')
            ->where('tournaments.0.winner', 'Tržac'));
        $this->get(route('home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('last.matches.0.label', 'Finale')
            ->where('league.table.0.name', 'Tržac'));
    }

    public function test_places_for_the_finals_are_shown_from_the_first_tournament_on(): void
    {
        $this->tournament();
        $this->entry('Tržac');
        $this->entry('Gata');
        $this->win('Tržac', 'Gata', 1, MatchStage::Final);
        $this->approve();

        // Nine more in the calendar: one of ten is less than 33 %, but it is all that was played.
        for ($i = 0; $i < 9; $i++) {
            $this->tournament(status: TournamentStatus::Planned);
        }

        $this->get(route('league.table'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows.0.finals', true)
            ->where('rows.1.finals', true));
    }

    public function test_the_home_page_shows_the_last_table_until_the_new_season_has_one(): void
    {
        $this->tournament();
        $this->entry('Tržac');
        $this->entry('Gata');
        $this->win('Tržac', 'Gata', 1, MatchStage::Final);
        $this->approve();
        Season::query()->update(['status' => SeasonStatus::Finished]);
        Season::create(['year' => 2028, 'name' => 'C-Liga 2028', 'status' => SeasonStatus::Active]);

        $this->get(route('home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('season', 2028)
            ->where('league.season', 2027)
            ->has('league.table', 2));
    }

    public function test_the_profile_of_a_player_has_his_goals_by_team(): void
    {
        $this->tournament();
        $this->entry('Tržac');
        $this->entry('Gata');
        $player = $this->scorer('Tržac', $this->win('Tržac', 'Gata', 1, MatchStage::Final), goals: 2);
        $this->approve();

        // The next tournament for another team; his goal in a match that is still played is hidden.
        $this->tournament(status: TournamentStatus::InProgress);
        foreach (['Tržac', 'Gata', 'Pivnice', 'Rujnica'] as $name) {
            $this->entry($name);
        }
        $this->scorer('Gata', $this->win('Gata', 'Tržac', 1));
        $match = $this->win('Pivnice', 'Gata', 2);
        $match->update(['status' => MatchStatus::InProgress, 'winner_entry_id' => null]);
        $this->scorer('Gata', $match);

        $this->get(route('players.show', $player))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('guest/players/show', false)
            ->where('player.name', 'Amar Šarić')
            ->where('rank', 1)
            ->where('totals', ['goals' => 3, 'tournaments' => 2])
            ->where('teams.0.name', 'Tržac')
            ->where('teams.0.goals', 2)
            ->where('teams.1.goals', 1)
            ->has('tournaments', 2));
    }

    public function test_the_page_of_a_team_has_its_matches_tournaments_and_players(): void
    {
        $this->tournament();
        $this->entry('Tržac');
        $this->entry('Gata');
        $this->scorer('Tržac', $this->win('Tržac', 'Gata', 1, MatchStage::Final, '3:1'), goals: 2);
        $this->approve();

        // Now it is on the pitch: no score, and nothing of this match is counted yet.
        $this->tournament(status: TournamentStatus::InProgress);
        $this->tournament->update(['starts_on' => '2027-07-01', 'ends_on' => '2027-07-02']);
        foreach (['Tržac', 'Gata', 'Pivnice', 'Rujnica'] as $name) {
            $this->entry($name);
        }
        $match = $this->win('Tržac', 'Pivnice', 1);
        $match->update(['status' => MatchStatus::InProgress, 'winner_entry_id' => null]);
        $this->scorer('Tržac', $match);
        $this->win('Gata', 'Rujnica', 1);

        $team = $this->entries['Tržac']->team()->firstOrFail();
        $team->update(['representative_name' => 'Tajni Predstavnik', 'representative_phone' => '061 111 222']);

        $this->get(route('teams.show', $team))
            ->assertOk()
            ->assertDontSee('Tajni')
            ->assertDontSee('061 111 222')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('guest/teams/show', false)
                ->where('team.name', 'Tržac')
                ->where('standing.rank', 1)
                ->where('totals', ['tournaments' => 2, 'matches' => 1, 'wins' => 1, 'goals' => 3])
                ->has('last.matches', 1)
                ->where('last.matches.0.status', 'on_pitch')
                ->where('last.matches.0.score', null)
                ->has('tournaments', 2)
                ->where('tournaments.0.placement', null)
                ->where('tournaments.1.placement', 1)
                ->where('players.season', 2027)
                ->has('players.rows', 1)
                ->where('players.rows.0.goals', 2));
    }

    public function test_a_team_that_has_not_played_has_a_page_too(): void
    {
        $this->tournament(status: TournamentStatus::Planned);
        $this->entry('Tržac');

        $this->get(route('teams.show', $this->entries['Tržac']->team_id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('standing', null)
            ->where('last', null)
            ->where('totals.tournaments', 0)
            ->has('tournaments', 1)
            ->has('players.rows', 0));
    }

    public function test_scorers_with_the_same_name_are_told_apart_by_the_team(): void
    {
        $this->tournament();
        $this->entry('Tržac');
        $this->entry('Gata');
        $match = $this->win('Tržac', 'Gata', 1, MatchStage::Final);
        foreach (['Tržac' => 2, 'Gata' => 1] as $team => $goals) {
            $player = Player::create(['first_name' => 'Amar', 'last_name' => 'Begić']);
            TournamentPlayer::create(['tournament_team_id' => $this->entries[$team]->id, 'player_id' => $player->id]);
            foreach (range(1, $goals) as $goal) {
                Goal::create(['match_id' => $match->id, 'player_id' => $player->id, 'team_id' => $this->entries[$team]->team_id, 'entry_no' => (int) $match->goals()->max('entry_no') + 1]);
            }
        }
        $this->approve();

        $this->get(route('league.scorers'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows.0.team', 'Tržac')
            ->where('rows.1.team', 'Gata'));
    }

    public function test_an_unknown_season_does_not_exist(): void
    {
        $this->tournament();

        $this->get(route('league.table', ['sezona' => 2027]))->assertOk();
        $this->get(route('league.table', ['sezona' => 1999]))->assertNotFound();
    }

    public function test_a_season_that_is_being_played_is_shown_even_if_nobody_activated_it(): void
    {
        Season::create(['year' => 2026, 'name' => 'C-Liga 2026', 'status' => SeasonStatus::Finished]);
        $this->liveTournament();
        Season::query()->where('year', 2027)->update(['status' => SeasonStatus::Draft]);

        $this->get(route('home'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('season', 2027)
            ->has('live', 1));
    }

    public function test_search_works_without_bosnian_letters(): void
    {
        $this->liveTournament();

        $this->get(route('home', ['trazi' => 'saric']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('search')
                ->reloadOnly('search', fn (AssertableInertia $reload) => $reload
                    ->where('search.players.0.name', 'Amar Šarić')
                    ->where('search.players.0.team', 'Tržac')
                    ->has('search.teams', 0)));

        $this->get(route('home', ['trazi' => 'TRZAC']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->reloadOnly('search', fn (AssertableInertia $reload) => $reload
                    ->where('search.teams.0.name', 'Tržac')));
    }
}
