<?php

namespace Tests\Feature\League;

use App\Enums\MatchStage;
use App\Enums\PointAdjustmentReason;
use App\Enums\TournamentStatus;
use App\League\LeagueTable;
use App\League\LeagueTableRow;
use App\Models\PointAdjustment;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, section 2.
 */
class LeagueTableTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    /**
     * T1: A 7, C 3, B 1 (third), D 1.
     * T2: B 7, A 3, C 1.
     */
    private function twoApprovedTournaments(): void
    {
        $this->tournament();
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->entry($name);
        }
        $this->win('A', 'B', 1, score: '3:0');
        $this->win('C', 'D', 1);
        $this->win('B', 'D', 2, MatchStage::ThirdPlace);
        $this->win('A', 'C', 2, MatchStage::Final);
        $this->approve();

        $this->tournament();
        foreach (['A', 'B', 'C'] as $name) {
            $this->entry($name);
        }
        $this->win('B', 'C', 1);
        $this->bye('A', 1);
        $this->win('B', 'A', 2, MatchStage::Final);
        $this->approve();
    }

    /** @return array<string, LeagueTableRow> team name → row */
    private function leagueTable(): array
    {
        $rows = (new LeagueTable(Season::firstOrFail()))->rows();

        return $rows->keyBy(fn (LeagueTableRow $row): string => $row->team->name)->all();
    }

    /** @return list<string> */
    private function order(): array
    {
        return array_keys($this->leagueTable());
    }

    public function test_points_of_approved_tournaments_and_adjustments_are_added_up(): void
    {
        $this->twoApprovedTournaments();

        // A submitted tournament that is not approved yet does not count.
        $this->tournament(status: TournamentStatus::Submitted);
        $this->entry('D');
        $this->entry('A');
        $this->win('D', 'A', 1, MatchStage::Final);

        PointAdjustment::create([
            'season_id' => Season::firstOrFail()->id,
            'team_id' => Team::where('name', 'C')->firstOrFail()->id,
            'points' => -1,
            'reason' => PointAdjustmentReason::NoShow,
        ]);

        $table = $this->leagueTable();

        $this->assertSame(['A', 'B', 'C', 'D'], $this->order());
        $this->assertSame(10, $table['A']->points);   // 7 + 3
        $this->assertSame(8, $table['B']->points);    // 1 + 7
        $this->assertSame(3, $table['C']->points);    // 3 + 1 - 1
        $this->assertSame(-1, $table['C']->adjustmentPoints);
        $this->assertSame(1, $table['D']->points);    // only T1 counts
        $this->assertSame(1, $table['D']->participations);
        $this->assertSame(0, $table['A']->bonus);     // the season is not finished
        $this->assertSame([7, 3], array_values($table['A']->perTournament));
        $this->assertSame(1, $table['A']->rank);
    }

    public function test_a_penalty_counts_only_when_its_tournament_is_approved(): void
    {
        $this->twoApprovedTournaments();
        $this->tournament(status: TournamentStatus::InProgress);
        PointAdjustment::create([
            'season_id' => Season::firstOrFail()->id,
            'team_id' => Team::where('name', 'C')->firstOrFail()->id,
            'tournament_id' => $this->tournament->id,
            'points' => -1,
            'reason' => PointAdjustmentReason::NoShow,
        ]);

        $this->assertSame(0, $this->leagueTable()['C']->adjustmentPoints);

        $this->tournament->update(['status' => TournamentStatus::Approved]);
        $this->assertSame(-1, $this->leagueTable()['C']->adjustmentPoints);
    }

    public function test_full_attendance_bonus_when_every_tournament_is_approved(): void
    {
        $this->twoApprovedTournaments();

        $table = $this->leagueTable();

        $this->assertSame(20, $table['A']->bonus);
        $this->assertSame(30, $table['A']->points);
        $this->assertSame(28, $table['B']->points);
        $this->assertSame(24, $table['C']->points);
        $this->assertSame(0, $table['D']->bonus);    // played 1 of 2
        $this->assertSame(1, $table['D']->points);
    }

    public function test_finals_need_a_third_of_the_tournaments(): void
    {
        $this->twoApprovedTournaments();
        // Two more tournaments in the calendar, still planned: 4 in total.
        $this->tournament(status: TournamentStatus::Planned);
        $this->tournament(status: TournamentStatus::Planned);

        $table = $this->leagueTable();

        $this->assertTrue($table['A']->qualifiesForFinals);  // 2 of 4 = 50 %
        $this->assertFalse($table['D']->qualifiesForFinals); // 1 of 4 = 25 %
    }

    public function test_equal_points_better_placings_first(): void
    {
        // P wins a 2-team tournament: 3 points, 1st place.
        $this->tournament();
        $this->entry('P');
        $this->entry('R');
        $this->win('P', 'R', 1, MatchStage::Final);
        $this->approve();

        // Q loses a final: 3 points, 2nd place.
        $this->tournament();
        foreach (['Q', 'S', 'T', 'U'] as $name) {
            $this->entry($name);
        }
        $this->win('Q', 'S', 1);
        $this->win('T', 'U', 1);
        $this->win('T', 'Q', 2, MatchStage::Final);
        $this->approve(thirdPlace: 'S');

        $order = $this->order();

        $this->assertSame(3, $this->leagueTable()['P']->points);
        $this->assertSame(3, $this->leagueTable()['Q']->points);
        $this->assertLessThan(array_search('Q', $order, true), array_search('P', $order, true));
    }

    public function test_equal_points_and_placings_then_goal_difference(): void
    {
        // X and Y each win once against each other: same points, placings, head-to-head.
        $this->tournament();
        $this->entry('X');
        $this->entry('Y');
        $this->win('X', 'Y', 1, MatchStage::Final, score: '5:0');
        $this->approve();

        $this->tournament();
        $this->entry('X');
        $this->entry('Y');
        $this->win('Y', 'X', 1, MatchStage::Final, score: '1:0');
        $this->approve();

        $table = $this->leagueTable();

        $this->assertSame($table['X']->points, $table['Y']->points);
        $this->assertSame(4, $table['X']->goalDifference());
        $this->assertSame(['X', 'Y'], $this->order());
    }
}
