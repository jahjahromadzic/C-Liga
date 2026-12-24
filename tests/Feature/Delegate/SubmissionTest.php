<?php

namespace Tests\Feature\Delegate;

use App\Enums\ChargeStatus;
use App\Enums\ChargeType;
use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Enums\UserRole;
use App\League\TournamentCard;
use App\Models\Charge;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\TournamentPlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\League\BuildsTournaments;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, section 15.
 */
class SubmissionTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $delegate = User::factory()->create();
        $this->actingAs($delegate);
        $this->tournament(status: TournamentStatus::InProgress);
        $this->tournament->update(['delegate_id' => $delegate->id]);

        foreach (['A', 'B', 'C'] as $team) {
            $this->entry($team);
        }
    }

    /** A–B, C goes through, A–C is the final: A plays two matches, B and C one. */
    private function play(): GameMatch
    {
        $first = $this->win('A', 'B', 1);
        $this->bye('C', 1);
        $this->win('A', 'C', 2, MatchStage::Final);

        return $first;
    }

    private function player(string $name, string $entry): Player
    {
        $player = Player::create(['first_name' => 'Test', 'last_name' => $name]);
        TournamentPlayer::create(['tournament_team_id' => $this->entries[$entry]->id, 'player_id' => $player->id]);

        return $player;
    }

    private function goals(GameMatch $match, Player $player, string $entry, int $count): void
    {
        foreach (range(1, $count) as $n) {
            Goal::create(['match_id' => $match->id, 'player_id' => $player->id, 'team_id' => $this->entries[$entry]->team_id]);
        }
    }

    private function award(string $award, ?int $id): void
    {
        $this->post(route('delegate.submission.award', $this->tournament), ['award' => $award, 'id' => $id])->assertRedirect();
        $this->tournament->refresh();
    }

    /** Everything that has to be entered before sending, apart from the awards. */
    private function enterDetails(): void
    {
        foreach (['organizer_president', 'leader', 'referees', 'timekeeper'] as $name) {
            $this->post(route('delegate.submission.detail', $this->tournament), ['name' => $name, 'value' => 'Neko Nekić'])->assertRedirect();
        }

        GameMatch::query()->whereNotNull('away_entry_id')->update(['home_fouls' => 4, 'away_fouls' => 3]);
        $this->post(route('delegate.submission.charity', $this->tournament), ['amount' => 701.2]);
        $this->tournament->refresh();
    }

    public function test_nothing_can_be_entered_before_the_final_is_finished(): void
    {
        $player = $this->player('Alić', 'A');
        $this->win('A', 'B', 1);

        $this->award('best_player', $player->id);
        $this->post(route('delegate.submission.submit', $this->tournament));

        $this->assertNull($this->tournament->refresh()->best_player_id);
        $this->assertSame(TournamentStatus::InProgress, $this->tournament->status);
        $this->get(route('delegate.submission.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canEnterData', false)->whereNot('problem', null));
    }

    public function test_the_delegate_enters_the_awards_and_submits(): void
    {
        $match = $this->play();
        $scorer = $this->player('Alić', 'A');
        $goalkeeper = $this->player('Begić', 'B');
        $this->goals($match, $scorer, 'A', 2);

        $this->award('best_player', $scorer->id);
        $this->award('best_goalkeeper', $goalkeeper->id);
        $this->award('fair_play', $this->entries['C']->team_id);
        $this->enterDetails();

        $this->get(route('delegate.submission.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('delegate/submission/index')
                ->where('podium', ['A', 'C', 'B'])
                ->where('awards.top_scorer', $scorer->id)
                ->where('details.referees', 'Neko Nekić')
                ->where('missing', [])
                ->where('emptyOptional', ['sanitet', 'dodatni sadržaj'])
                ->where('withoutFouls.count', 0));

        $this->post(route('delegate.submission.submit', $this->tournament));

        $this->tournament->refresh();
        $this->assertSame(TournamentStatus::Submitted, $this->tournament->status);
        $this->assertNotNull($this->tournament->submitted_at);
        $this->assertSame($scorer->id, $this->tournament->top_scorer_id);
        $this->assertSame($goalkeeper->id, $this->tournament->best_goalkeeper_id);
        $this->assertSame('701.20', $this->tournament->charity_amount);

        // From now on the delegate only looks.
        $this->post(route('delegate.submission.award', $this->tournament), ['award' => 'best_player', 'id' => null])->assertForbidden();
        $this->get(route('delegate.submission.show', $this->tournament))->assertOk();
    }

    public function test_equal_goals_go_to_the_player_with_fewer_matches(): void
    {
        $match = $this->play();
        $this->goals($match, $this->player('Alić', 'A'), 'A', 2);
        $fewer = $this->player('Begić', 'B');
        $this->goals($match, $fewer, 'B', 2);

        $this->get(route('delegate.submission.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('scorers.players', 1)->where('awards.top_scorer', $fewer->id));
    }

    public function test_when_players_are_still_equal_the_delegate_chooses(): void
    {
        $match = $this->play();
        $first = $this->player('Begić', 'B');
        $second = $this->player('Delić', 'B');
        $this->goals($match, $first, 'B', 2);
        $this->goals($match, $second, 'B', 2);
        $other = $this->player('Alić', 'A');

        $this->award('top_scorer', $other->id);
        $this->assertNull($this->tournament->top_scorer_id);

        $this->award('top_scorer', $second->id);
        $this->assertSame($second->id, $this->tournament->top_scorer_id);
    }

    public function test_only_players_of_this_tournament_can_be_chosen(): void
    {
        $this->play();
        $stranger = Player::create(['first_name' => 'Neko', 'last_name' => 'Drugi']);

        $this->award('best_player', $stranger->id);

        $this->assertNull($this->tournament->best_player_id);
    }

    public function test_it_is_not_sent_until_everything_required_is_entered(): void
    {
        $this->play();
        $player = $this->player('Alić', 'A');

        $this->enterDetails();
        $this->post(route('delegate.submission.submit', $this->tournament));
        $this->assertSame(TournamentStatus::InProgress, $this->tournament->refresh()->status);
        $this->get(route('delegate.submission.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('missing', ['najbolji igrač', 'najbolji vratar']));

        // Fouls of one match are missing.
        $this->award('best_player', $player->id);
        $this->award('best_goalkeeper', $player->id);
        $match = GameMatch::query()->whereNotNull('away_entry_id')->firstOrFail();
        $match->update(['away_fouls' => null]);
        $this->post(route('delegate.submission.submit', $this->tournament));
        $this->assertSame(TournamentStatus::InProgress, $this->tournament->refresh()->status);

        // Fair play, medical staff and extras may stay empty.
        $match->update(['away_fouls' => 0]);
        $this->post(route('delegate.submission.submit', $this->tournament));
        $this->assertSame(TournamentStatus::Submitted, $this->tournament->refresh()->status);
    }

    public function test_admins_are_told_and_open_the_card(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->play();
        $this->enterDetails();

        $this->post(route('delegate.submission.submit', $this->tournament));

        $this->assertCount(1, $admin->notifications);
        $this->actingAs($admin)
            ->get(route('delegate.submission.card', $this->tournament))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_the_card_is_a_pdf_and_opens_once_everything_is_played(): void
    {
        $this->win('A', 'B', 1);
        $this->bye('C', 1);
        $this->get(route('delegate.submission.card', $this->tournament))->assertNotFound();

        $this->win('A', 'C', 2, MatchStage::Final);
        $response = $this->get(route('delegate.submission.card', $this->tournament))->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_the_card_is_worked_out_from_the_results(): void
    {
        $match = $this->play();
        $this->goals($match, $this->player('Alić', 'A'), 'A', 2);
        $this->post(route('delegate.matches.fouls', [$this->tournament, $match]), ['home_fouls' => 4, 'away_fouls' => 5])->assertRedirect();

        $card = (new TournamentCard($this->tournament->refresh()))->data();
        $rows = array_column($card['matches'], 'value', 'label');

        $this->assertTrue($card['draft']);
        $this->assertSame(['A', 'C', 'B'], $card['podium']);
        $this->assertSame('A – C 2:1', $card['final']);
        $this->assertSame(['3', '1', '2', '6'], array_column($card['figures'], 'value'));
        $this->assertSame(['label' => 'Najbolji strijelac', 'value' => 'Test Alić', 'detail' => 'A, golova: 2'], $card['awards'][0]);
        $this->assertSame('9 (upisano 1 od 2 utakmica)', $rows['Prekršaja']);
        $this->assertSame('3,0', $rows['Golova po utakmici']);
        $this->assertSame('40', $rows['Ukupno minuta']);
    }

    public function test_the_card_does_not_count_a_team_that_did_not_come(): void
    {
        $this->entry('D', status: RegistrationStatus::NoShow);
        $this->entry('B', reentryOf: 'B');
        $this->play();
        $this->player('Alić', 'A');
        $this->player('Begić', 'D');

        $card = (new TournamentCard($this->tournament->refresh()))->data();

        $this->assertSame(['3', '1', '2', '6'], array_column($card['figures'], 'value'));
        // Teams entered again, but the admin did not enter the price: not "nema".
        $this->assertNull(array_column($card['money'], 'value', 'label')['Dokup']);
    }

    public function test_the_card_has_the_order_of_all_teams(): void
    {
        $this->entry('D', status: RegistrationStatus::NoShow);
        $this->entry('B', reentryOf: 'B');
        $this->play();

        $card = (new TournamentCard($this->tournament->refresh()))->data();

        // A won two rounds, C one (it went through without a match).
        $this->assertSame([
            [1, 'A', '7'],
            [2, 'C', '3'],
            [3, 'B', '1'],
            [4, 'B *', '-'],
            [5, 'D', 'nije došla'],
        ], $this->standings($card['standings']));
        $this->assertSame([
            'Poredak još nije konačan, jer liga nije odobrila turnir.',
            '* Dodatna prijava, ne nosi bodove.',
        ], $card['standingsNotes']);
    }

    public function test_the_order_is_final_once_the_admin_chose_the_third_team(): void
    {
        $this->entry('D');
        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);
        $this->win('A', 'C', 2, MatchStage::Final);
        $this->tournament->update(['status' => TournamentStatus::Submitted]);

        $card = (new TournamentCard($this->tournament->refresh()))->data();
        $this->assertSame(
            ['Poredak još nije konačan, jer liga nije odobrila turnir. Treće mjesto bira admin: B ili D.'],
            $card['standingsNotes'],
        );

        $this->approve('D');
        $card = (new TournamentCard($this->tournament->refresh()))->data();
        $this->assertSame([[1, 'A', '7'], [2, 'C', '3'], [3, 'D', '1'], [4, 'B', '1']], $this->standings($card['standings']));
        $this->assertSame([], $card['standingsNotes']);
    }

    public function test_the_order_at_the_finale_has_no_points(): void
    {
        $this->tournament(TournamentType::Finals);
        foreach (['A', 'B', 'C'] as $team) {
            $this->entry($team);
        }
        $this->play();
        $this->approve();

        $card = (new TournamentCard($this->tournament->refresh()))->data();
        $this->assertSame([[1, 'A', ''], [2, 'C', ''], [3, 'B', '']], $this->standings($card['standings']));
        $this->assertSame(['Finale ne nosi bodove za tabelu lige.'], $card['standingsNotes']);
    }

    public function test_an_awarded_match_at_the_finale_adds_no_goals(): void
    {
        $this->tournament(TournamentType::Finals);
        $this->entry('A');
        $this->entry('B');
        $this->win('A', 'B', 1, MatchStage::Final, '3:0')->update(['result_type' => MatchResultType::Forfeit]);

        $card = (new TournamentCard($this->tournament))->data();
        $this->assertSame('0', array_column($card['figures'], 'value', 'label')['golova']);
    }

    /**
     * @param  list<array{place: int, name: string, points: string, earns: bool}>  $rows
     * @return list<array{int, string, string}>
     */
    private function standings(array $rows): array
    {
        return array_map(fn (array $row): array => [$row['place'], $row['name'], $row['points']], $rows);
    }

    public function test_before_sending_the_delegate_sees_what_is_not_paid(): void
    {
        $this->play();
        Charge::create([
            'season_id' => $this->tournament->season_id,
            'tournament_id' => $this->tournament->id,
            'team_id' => $this->entries['A']->team_id,
            'type' => ChargeType::ExtraPlayer,
            'amount' => 50,
            'status' => ChargeStatus::Unpaid,
        ]);

        $this->get(route('delegate.submission.show', $this->tournament))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('unpaid.count', 1)
                ->where('unpaid.amount', fn (int|float $amount): bool => (float) $amount === 50.0));
    }

    public function test_another_delegate_is_refused(): void
    {
        $this->play();
        $this->actingAs(User::factory()->create());

        $this->get(route('delegate.submission.show', $this->tournament))->assertForbidden();
        $this->get(route('delegate.submission.card', $this->tournament))->assertForbidden();
        $this->post(route('delegate.submission.submit', $this->tournament))->assertForbidden();
    }
}
