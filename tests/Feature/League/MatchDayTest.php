<?php

namespace Tests\Feature\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\League\GroupDraw;
use App\League\GroupStage;
use App\League\KnockoutDraw;
use App\League\MatchException;
use App\League\MatchResult;
use App\League\MatchSchedule;
use App\League\ScheduleRow;
use App\Models\Charge;
use App\Models\GameMatch;
use App\Models\PointAdjustment;
use App\Models\User;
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

    public function test_a_team_that_never_came_loses_and_gets_the_penalties(): void
    {
        $this->roundOne();
        $user = User::factory()->create();

        $this->result->noShow($this->match(1), $this->entries['A']->id, $user);

        $match = $this->match(1);
        $this->assertSame([0, 3], [$match->home_score, $match->away_score]);
        $this->assertSame($this->entries['B']->id, $match->winner_entry_id);
        $this->assertSame(RegistrationStatus::NoShow, $this->entries['A']->refresh()->status);
        $this->assertSame([-1], PointAdjustment::pluck('points')->all());
        $this->assertSame(50.0, (float) Charge::sum('amount'));

        // It came after all: everything is taken back.
        $this->result->reopen($this->match(1));
        $this->assertSame(RegistrationStatus::Registered, $this->entries['A']->refresh()->status);
        $this->assertSame(0, PointAdjustment::count() + Charge::count());
    }

    /** A, B and C everybody with everybody, and D, E and F too; two go through. */
    private function drawGroups(): User
    {
        $this->tournament(TournamentType::Regular, TournamentFormat::GroupsKnockout, TournamentStatus::Planned);
        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $team) {
            $this->entry($team);
        }
        (new GroupDraw($this->tournament))->drawManual([
            'A' => array_map(fn (string $team): int => $this->entries[$team]->id, ['A', 'B', 'C']),
            'B' => array_map(fn (string $team): int => $this->entries[$team]->id, ['D', 'E', 'F']),
        ], 2);

        return User::factory()->create();
    }

    private function groupWithoutA(): User
    {
        $user = $this->drawGroups();

        foreach ($this->matchesOf('A') as $match) {
            $this->result->noShow($match, $this->entries['A']->id, $user);
        }

        return $user;
    }

    /** @return list<GameMatch> */
    private function matchesOf(string $team): array
    {
        $id = $this->entries[$team]->id;

        return array_values(GameMatch::query()
            ->where(fn ($query) => $query->where('home_entry_id', $id)->orWhere('away_entry_id', $id))
            ->orderBy('match_no')->get()->all());
    }

    public function test_entering_the_same_absence_again_keeps_the_penalties(): void
    {
        $user = $this->groupWithoutA();
        [$first, $second] = $this->matchesOf('A');
        $this->assertSame([1, 1], [PointAdjustment::count(), Charge::count()]);

        $this->result->reopen($first);
        $this->assertSame($second->id, (int) Charge::firstOrFail()->match_id);
        $this->result->noShow($first, $this->entries['A']->id, $user);

        $this->assertSame([1, 1], [PointAdjustment::count(), Charge::count()]);
        $this->assertSame(RegistrationStatus::NoShow, $this->entries['A']->refresh()->status);

        // Both are open: only then is nothing left to pay.
        $this->result->reopen($first);
        $this->result->reopen($second);
        $this->assertSame([0, 0], [PointAdjustment::count(), Charge::count()]);
        $this->assertSame(RegistrationStatus::Registered, $this->entries['A']->refresh()->status);
    }

    /** A–C is given to C, although C did not come to B–C either. */
    public function test_the_same_absences_always_give_the_same_penalties(): void
    {
        $user = $this->drawGroups();
        $between = fn (string $one, string $two): GameMatch => array_values(array_uintersect(
            $this->matchesOf($one), $this->matchesOf($two), fn (GameMatch $a, GameMatch $b): int => $a->id <=> $b->id,
        ))[0];
        $matches = [[$between('B', 'C'), 'C'], [$between('A', 'B'), 'A'], [$between('A', 'C'), 'A']];
        usort($matches, fn (array $a, array $b): int => $a[0]->match_no <=> $b[0]->match_no);

        foreach ($matches as [$match, $absent]) {
            $this->result->noShow($match, $this->entries[$absent]->id, $user);
        }
        $state = fn (): array => [Charge::count(), (int) PointAdjustment::sum('points'), $this->entries['A']->refresh()->status, $this->entries['C']->refresh()->status];
        $before = $state();

        foreach ($matches as [$match, $absent]) {
            $this->result->reopen($match->refresh());
            $this->result->noShow($match, $this->entries[$absent]->id, $user);
            $this->assertSame($before, $state());
        }
    }

    public function test_a_team_that_missed_its_first_match_and_came_later_keeps_the_fine(): void
    {
        $user = $this->drawGroups();
        [$first, $second] = $this->matchesOf('A');
        $this->result->noShow($first, $this->entries['A']->id, $user);
        $this->result->finish($second, 1, 0);

        $this->result->reopen($first);
        $this->result->noShow($first, $this->entries['A']->id, $user);

        $this->assertSame([1, 1], [Charge::count(), PointAdjustment::count()]);
    }

    public function test_a_team_that_did_play_first_and_then_left_is_not_fined_after_a_correction(): void
    {
        $this->groupWithoutA();
        [$first] = $this->matchesOf('A');

        $this->result->reopen($first);
        $this->result->finish($first, 2, 1);

        $this->assertSame([0, 0], [PointAdjustment::count(), Charge::count()]);
        $this->assertSame(RegistrationStatus::Registered, $this->entries['A']->refresh()->status);
    }

    public function test_a_team_that_never_came_does_not_go_through_its_group(): void
    {
        $user = $this->drawGroups();
        $between = fn (string $one, string $two): GameMatch => array_values(array_uintersect(
            $this->matchesOf($one), $this->matchesOf($two), fn (GameMatch $a, GameMatch $b): int => $a->id <=> $b->id,
        ))[0];
        // Only B is here. The match of the two absent teams has to be given to one of them.
        $this->result->noShow($between('A', 'B'), $this->entries['A']->id, $user);
        $this->result->noShow($between('B', 'C'), $this->entries['C']->id, $user);
        $this->result->noShow($between('A', 'C'), $this->entries['A']->id, $user);
        foreach ($this->matchesOf('D') as $match) {
            $this->result->finish($match, $match->home_entry_id === $this->entries['D']->id ? 1 : 0, $match->home_entry_id === $this->entries['D']->id ? 0 : 1);
        }
        foreach ($this->matchesOf('E') as $match) {
            if ($match->status !== MatchStatus::Finished) {
                $this->result->finish($match, 2, 0);
            }
        }

        $through = (new GroupStage($this->tournament))->qualifiers()->pluck('id')->all();
        $this->assertCount(3, $through);
        $this->assertSame($this->entries['B']->id, $through[0]);
        $this->assertFalse((new KnockoutDraw($this->tournament))->canDrawCrosswise());
    }

    public function test_penalties_after_the_third_series_are_decided_by_one(): void
    {
        $this->roundOne();
        $this->result->finish($this->match(1), 1, 1, 3, 1);
        $this->result->finish($this->match(2), 1, 1, 7, 6);

        $this->expectException(MatchException::class);
        $this->result->finish($this->match(3), 1, 1, 7, 0);
    }

    public function test_a_team_that_leaves_after_playing_only_loses_the_match(): void
    {
        $this->roundOne();
        foreach ([1, 2, 3] as $number) {
            $this->result->finish($this->match($number), 1, 0);
        }
        $next = (new KnockoutDraw($this->tournament))->drawManual([
            [$this->entries['A']->id, $this->entries['G']->id],
            [$this->entries['C']->id, $this->entries['E']->id],
        ]);

        $this->result->noShow($next[0], $this->entries['A']->id, User::factory()->create());

        $this->assertSame($this->entries['G']->id, $next[0]->refresh()->winner_entry_id);
        $this->assertSame(RegistrationStatus::Registered, $this->entries['A']->refresh()->status);
        $this->assertSame(0, PointAdjustment::count() + Charge::count());
    }

    public function test_a_result_can_be_fixed_but_after_the_next_draw_the_winner_stays(): void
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

        $this->result->reopen($this->match(1));
        $this->result->finish($this->match(1), 1, 4);
        $this->assertSame([1, 4], [$this->match(1)->home_score, $this->match(1)->away_score]);

        $this->result->reopen($this->match(1));
        $this->expectException(MatchException::class);
        $this->expectExceptionMessage('Pobjednik mora ostati');
        $this->result->finish($this->match(1), 3, 1);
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
