<?php

namespace Tests\Feature\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\League\KnockoutDraw;
use App\League\MatchException;
use App\League\MatchResult;
use App\League\MatchSchedule;
use App\League\ScheduleRow;
use App\Models\GameMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, sections 8 and 11.
 */
class MatchDayTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private MatchResult $result;

    protected function setUp(): void
    {
        parent::setUp();
        $this->result = new MatchResult;
    }

    /** Round 1 drawn by hand: A–B, C–D, E–F, G goes through without playing. */
    private function roundOne(): void
    {
        $this->tournament(TournamentType::Regular, TournamentFormat::Knockout, TournamentStatus::Planned);

        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $team) {
            $this->entry($team);
        }

        (new KnockoutDraw($this->tournament))->drawManual([
            [$this->entries['A']->id, $this->entries['B']->id],
            [$this->entries['C']->id, $this->entries['D']->id],
            [$this->entries['E']->id, $this->entries['F']->id],
        ], byeEntryId: $this->entries['G']->id);
    }

    private function match(int $number): GameMatch
    {
        return GameMatch::query()->where('tournament_id', $this->tournament->id)->where('match_no', $number)->firstOrFail();
    }

    /** @return list<string> e.g. ["A-B Na terenu", ...] */
    private function schedule(): array
    {
        return (new MatchSchedule($this->tournament))->rows()
            ->map(fn (ScheduleRow $row): string => $row->match->homeEntry?->team?->name.'-'.$row->match->awayEntry?->team?->name.' '.$row->status->getLabel())
            ->values()
            ->all();
    }

    public function test_status_comes_from_the_order_and_the_score_stays_hidden(): void
    {
        $this->roundOne();

        $this->assertSame(['A-B Slijedi', 'C-D Na rasporedu', 'E-F Na rasporedu'], $this->schedule()); // bye not listed

        $this->result->start($this->match(1));
        $this->assertSame(['A-B Na terenu', 'C-D Slijedi', 'E-F Na rasporedu'], $this->schedule());

        $rows = (new MatchSchedule($this->tournament))->rows();
        $this->assertFalse($rows->first()?->showsScore());

        $this->result->finish($this->match(1), 2, 1);
        $this->assertSame(['A-B Završeno', 'C-D Slijedi', 'E-F Na rasporedu'], $this->schedule());
        $this->assertTrue((new MatchSchedule($this->tournament))->rows()->first()?->showsScore());
    }

    public function test_finish_sets_the_winner(): void
    {
        $this->roundOne();

        $this->result->finish($this->match(1), 0, 2); // straight from scheduled is fine too

        $match = $this->match(1);
        $this->assertSame(MatchStatus::Finished, $match->status);
        $this->assertSame($this->entries['B']->id, $match->winner_entry_id);
    }

    public function test_a_draw_needs_penalties_and_they_decide(): void
    {
        $this->roundOne();

        foreach ([[1, 1, null, null], [1, 1, 3, 3], [2, 1, 4, 3]] as [$h, $a, $hp, $ap]) {
            try {
                $this->result->finish($this->match(1), $h, $a, $hp, $ap);
                $this->fail("Accepted {$h}:{$a} ({$hp}:{$ap})");
            } catch (MatchException) {
                $this->assertSame(MatchStatus::Scheduled, $this->match(1)->status);
            }
        }

        $this->result->finish($this->match(1), 1, 1, 3, 4);

        $this->assertSame($this->entries['B']->id, $this->match(1)->winner_entry_id);
        $this->assertSame(4, $this->match(1)->away_penalties);
    }

    public function test_forfeit_is_three_nil(): void
    {
        $this->roundOne();

        $this->result->forfeit($this->match(2), $this->entries['D']->id);

        $match = $this->match(2);
        $this->assertSame([0, 3], [$match->home_score, $match->away_score]);
        $this->assertSame(MatchResultType::Forfeit, $match->result_type);
        $this->assertSame($this->entries['D']->id, $match->winner_entry_id);
    }

    public function test_a_result_can_be_fixed_until_the_next_round_is_drawn(): void
    {
        $this->roundOne();
        $this->result->finish($this->match(1), 2, 1);
        $this->result->finish($this->match(2), 2, 1);
        $this->result->finish($this->match(3), 2, 1);

        $this->result->reopen($this->match(1));
        $this->assertSame(MatchStatus::InProgress, $this->match(1)->status);
        $this->assertNull($this->match(1)->winner_entry_id);

        $this->result->finish($this->match(1), 0, 3);
        (new KnockoutDraw($this->tournament))->drawRandom();

        $this->expectException(MatchException::class);
        $this->result->reopen($this->match(1));
    }

    public function test_the_delegate_can_swap_matches_that_have_not_started(): void
    {
        $this->roundOne();
        $this->result->start($this->match(1));

        (new MatchSchedule($this->tournament))->moveDown($this->match(2));
        $this->assertSame(['A-B Na terenu', 'E-F Slijedi', 'C-D Na rasporedu'], $this->schedule());

        (new MatchSchedule($this->tournament))->moveUp($this->match(3));
        $this->assertSame(['A-B Na terenu', 'C-D Slijedi', 'E-F Na rasporedu'], $this->schedule());

        foreach ([fn () => (new MatchSchedule($this->tournament))->moveUp($this->match(1)),   // already started
            fn () => (new MatchSchedule($this->tournament))->moveUp($this->match(2)),          // first that waits
            fn () => (new MatchSchedule($this->tournament))->moveDown($this->match(3))] as $i => $move) {
            try {
                $move();
                $this->fail("Moved #{$i}");
            } catch (MatchException) {
                $this->assertSame(['A-B Na terenu', 'C-D Slijedi', 'E-F Na rasporedu'], $this->schedule());
            }
        }
    }

    public function test_nothing_changes_after_the_tournament_is_submitted(): void
    {
        $this->roundOne();
        $this->tournament->refresh()->update(['status' => TournamentStatus::Submitted]);

        $this->expectException(MatchException::class);
        $this->result->finish($this->match(1), 1, 0);
    }
}
