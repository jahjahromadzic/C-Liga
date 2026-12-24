<?php

namespace Tests\Feature\League;

use App\Enums\MatchStage;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentType;
use App\League\TournamentResult;
use App\Models\TournamentGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Each test builds a small tournament with a known outcome and checks every entry.
 * Rules: docs/LEAGUE_RULES.md, section 1.
 */
class TournamentResultTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    public function test_knockout_with_eight_teams_and_a_match_for_third_place(): void
    {
        $this->tournament();
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'] as $name) {
            $this->entry($name);
        }

        $this->win('A', 'B', 1, score: '3:0');
        $this->win('C', 'D', 1);
        $this->win('E', 'F', 1);
        $this->win('G', 'H', 1, score: '5:1');
        $this->win('A', 'C', 2);
        $this->win('E', 'G', 2);
        $this->win('C', 'G', 3, MatchStage::ThirdPlace);
        $this->win('A', 'E', 3, MatchStage::Final);

        $table = $this->table((new TournamentResult($this->tournament))->calculate());

        $this->assertSame([1, 15], $table['A']); // 3 rounds won
        $this->assertSame([2, 7], $table['E']);  // 2 rounds won
        $this->assertSame([3, 4], $table['C']);  // 1 round + half of 2
        $this->assertSame([4, 3], $table['G']);  // 1 round
        foreach (['B', 'D', 'F', 'H'] as $name) {
            $this->assertSame(1, $table[$name][1]);
        }
        // Round-1 losers are ordered by goal difference: F (-1), D (-1), B (-3), H (-4).
        $this->assertSame(8, $table['H'][0]);
    }

    public function test_a_bye_counts_as_a_won_round_and_the_only_semi_final_loser_is_third(): void
    {
        // Like Skokovi Cup 2026: an odd number of teams, one goes through without playing.
        $this->tournament();
        foreach (['A', 'B', 'C', 'D', 'E'] as $name) {
            $this->entry($name);
        }

        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);
        $this->bye('E', 1);
        $this->win('A', 'C', 2);
        $this->bye('E', 2);
        $this->win('E', 'A', 3, MatchStage::Final);

        $result = new TournamentResult($this->tournament);
        $table = $this->table($result->calculate());

        $this->assertSame([1, 15], $table['E']); // bye, bye, final
        $this->assertSame([2, 7], $table['A']);
        $this->assertSame([3, 4], $table['C']);  // only semi-final loser → third with bonus
        $this->assertSame(1, $table['B'][1]);
        $this->assertSame(1, $table['D'][1]);
        $this->assertSame([$this->entries['C']->id], $result->thirdPlaceCandidates());
    }

    public function test_admin_chooses_third_place_when_two_teams_lost_in_the_semi_finals(): void
    {
        $this->tournament();
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->entry($name);
        }

        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);
        $this->win('A', 'C', 2, MatchStage::Final);

        $result = new TournamentResult($this->tournament);

        $this->assertEqualsCanonicalizing(
            [$this->entries['B']->id, $this->entries['D']->id],
            $result->thirdPlaceCandidates(),
        );

        // Without a choice nobody gets the bonus.
        $table = $this->table($result->calculate());
        $this->assertSame(1, $table['B'][1]);
        $this->assertSame(1, $table['D'][1]);

        // With the admin's choice, D is third with the bonus (1 + half of 0 rounds = 1).
        $table = $this->table($result->calculate(thirdPlaceEntryId: $this->entries['D']->id));
        $this->assertSame(3, $table['D'][0]);
        $this->assertSame(4, $table['B'][0]);

        $this->expectException(InvalidArgumentException::class);
        $result->calculate(thirdPlaceEntryId: $this->entries['A']->id);
    }

    public function test_a_re_entry_earns_no_points_and_the_first_entry_keeps_its_own(): void
    {
        $this->tournament();
        foreach (['A', 'B', 'C', 'D', 'E'] as $name) {
            $this->entry($name);
        }
        $this->entry('D', reentryOf: 'D');

        $this->win('A', 'B', 1);
        $this->win('C', 'D', 1);
        $this->win('D*', 'E', 1);
        $this->win('A', 'C', 2);
        $this->bye('D*', 2);
        $this->win('A', 'D*', 3, MatchStage::Final);

        $table = $this->table((new TournamentResult($this->tournament))->calculate());

        $this->assertSame([1, 15], $table['A']);
        $this->assertSame([2, 0], $table['D*']); // reached the final, still 0 points
        $this->assertSame([3, 4], $table['C']);
        $this->assertSame(1, $table['D'][1]);    // the first entry keeps its participation point
    }

    public function test_group_winner_counts_two_rounds_when_only_one_team_goes_through(): void
    {
        $this->tournament(format: TournamentFormat::GroupsKnockout);
        $groupA = TournamentGroup::create(['tournament_id' => $this->tournament->id, 'name' => 'A', 'advance_count' => 1]);
        $groupB = TournamentGroup::create(['tournament_id' => $this->tournament->id, 'name' => 'B', 'advance_count' => 1]);

        foreach (['A1', 'A2', 'A3'] as $name) {
            $this->entry($name, group: $groupA);
        }
        foreach (['B1', 'B2', 'B3'] as $name) {
            $this->entry($name, group: $groupB);
        }

        $this->win('A1', 'A2', 1, MatchStage::Group, group: $groupA);
        $this->win('A1', 'A3', 1, MatchStage::Group, group: $groupA);
        $this->win('A2', 'A3', 1, MatchStage::Group, group: $groupA);
        $this->win('B1', 'B2', 1, MatchStage::Group, group: $groupB);
        $this->win('B1', 'B3', 1, MatchStage::Group, group: $groupB);
        $this->win('B3', 'B2', 1, MatchStage::Group, group: $groupB);
        $this->win('A1', 'B1', 2, MatchStage::Final);

        $table = $this->table((new TournamentResult($this->tournament))->calculate());

        $this->assertSame([1, 15], $table['A1']); // group (2) + final (1) = 3 rounds
        $this->assertSame([2, 7], $table['B1']);  // group (2)
        foreach (['A2', 'A3', 'B2', 'B3'] as $name) {
            $this->assertSame(1, $table[$name][1]);
        }
    }

    /**
     * Gata 2026: 20 teams, six groups of three and one of two, two from each group go through,
     * 19 group and 13 knockout matches. Points as published by the league.
     */
    public function test_group_winners_count_two_rounds_and_runners_up_one_as_in_gata_2026(): void
    {
        $this->groupTournament(['A' => 3, 'B' => 3, 'C' => 3, 'D' => 3, 'E' => 3, 'F' => 3, 'G' => 2]);

        foreach ([['A1', 'B2'], ['B1', 'A2'], ['C1', 'D2'], ['D1', 'C2'], ['E1', 'F2'], ['F1', 'G2'], ['G1', 'E2']] as [$winner, $loser]) {
            $this->win($winner, $loser, 2);
        }
        $this->win('A1', 'E1', 3);
        $this->win('B1', 'F1', 3);
        $this->win('C1', 'G1', 3);
        $this->bye('D1', 3);
        $this->win('A1', 'C1', 4);
        $this->win('B1', 'D1', 4);
        $this->win('A1', 'B1', 5, MatchStage::Final);

        $table = $this->table((new TournamentResult($this->tournament))->calculate($this->entries['C1']->id));

        $this->assertSame([
            127, 63, 39, 31, 15, 15, 15, 3, 3, 3, 3, 3, 3, 3, 1, 1, 1, 1, 1, 1,
        ], $this->pointsByPlace($table));
        $this->assertSame([1, 127], $table['A1']);
    }

    /** Brekovica 2026: 24 teams, eight groups of three; three runners-up reach the quarter-finals. */
    public function test_runners_up_who_go_on_stay_one_step_behind_as_in_brekovica_2026(): void
    {
        $this->groupTournament(array_fill_keys(range('A', 'H'), 3));

        foreach ([['A1', 'B1'], ['C1', 'D2'], ['D1', 'C2'], ['E1', 'F2'], ['F1', 'E2'], ['B2', 'G1'], ['G2', 'H1'], ['H2', 'A2']] as [$winner, $loser]) {
            $this->win($winner, $loser, 2);
        }
        foreach ([['A1', 'B2'], ['C1', 'G2'], ['D1', 'H2'], ['E1', 'F1']] as [$winner, $loser]) {
            $this->win($winner, $loser, 3);
        }
        $this->win('A1', 'C1', 4);
        $this->win('D1', 'E1', 4);
        $this->win('A1', 'D1', 5, MatchStage::Final);

        $table = $this->table((new TournamentResult($this->tournament))->calculate($this->entries['C1']->id));
        $points = array_column($table, 1);
        rsort($points);

        // The league gave 35 to the third team; by čl. 3.6 it is 39 (Q1).
        $this->assertSame([
            127, 63, 39, 31, 15, 7, 7, 7, 7, 7, 7, 3, 3, 3, 3, 3, 1, 1, 1, 1, 1, 1, 1, 1,
        ], $points);
        // Who came further is placed better, also with equal points.
        $this->assertLessThan($table['B1'][0], $table['B2'][0]);
        $this->assertSame([7, 7], [$table['B1'][1], $table['B2'][1]]);
    }

    /**
     * Groups A, B … in which 1 beats everybody and 2 beats the rest; two go through.
     *
     * @param  array<string, int>  $sizes  group → number of teams
     */
    private function groupTournament(array $sizes): void
    {
        $this->tournament(format: TournamentFormat::GroupsKnockout);

        foreach ($sizes as $name => $size) {
            $group = TournamentGroup::create(['tournament_id' => $this->tournament->id, 'name' => $name, 'advance_count' => 2]);

            foreach (range(1, $size) as $n) {
                $this->entry("{$name}{$n}", group: $group);
            }

            foreach (range(1, $size) as $winner) {
                for ($loser = $winner + 1; $loser <= $size; $loser++) {
                    $this->win("{$name}{$winner}", "{$name}{$loser}", 1, MatchStage::Group, group: $group);
                }
            }
        }
    }

    /**
     * @param  array<string, array{int, int}>  $table
     * @return list<int>
     */
    private function pointsByPlace(array $table): array
    {
        usort($table, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($table, 1);
    }

    public function test_disqualified_team_earns_no_points_and_is_placed_last(): void
    {
        $this->tournament();
        $this->entry('A');
        $this->entry('B');
        $this->entry('C', status: RegistrationStatus::Disqualified);

        $this->win('A', 'B', 1, MatchStage::Final);

        $table = $this->table((new TournamentResult($this->tournament))->calculate());

        $this->assertSame([1, 3], $table['A']);
        $this->assertSame([2, 1], $table['B']);
        $this->assertSame([3, 0], $table['C']);
    }

    public function test_the_finale_gives_no_league_points(): void
    {
        $this->tournament(TournamentType::Finals);
        $this->entry('A');
        $this->entry('B');

        $this->win('A', 'B', 1, MatchStage::Final);

        $table = $this->table((new TournamentResult($this->tournament))->calculate());

        $this->assertSame([1, 0], $table['A']);
        $this->assertSame([2, 0], $table['B']);
    }
}
