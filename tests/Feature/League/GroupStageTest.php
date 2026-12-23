<?php

namespace Tests\Feature\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\League\DrawException;
use App\League\GroupDraw;
use App\League\GroupStage;
use App\League\GroupStandingRow;
use App\League\GroupStandings;
use App\League\KnockoutDraw;
use App\Models\GameMatch;
use App\Models\TournamentGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, sections 4 and 10.
 */
class GroupStageTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private function newTournament(string ...$teams): void
    {
        $this->tournament(TournamentType::Regular, TournamentFormat::GroupsKnockout, TournamentStatus::Planned);

        foreach ($teams as $team) {
            $this->entry($team);
        }
    }

    private function id(string $entry): int
    {
        return $this->entries[$entry]->id;
    }

    /** Manual group draw: ['A' => ['A1', 'A2'], ...] */
    private function drawGroups(array $groups, int $advance): void
    {
        $ids = array_map(fn (array $names): array => array_map(fn (string $n): int => $this->id($n), $names), $groups);

        (new GroupDraw($this->tournament))->drawManual($ids, $advance);
    }

    private function group(string $name): TournamentGroup
    {
        return TournamentGroup::query()->where('tournament_id', $this->tournament->id)->where('name', $name)->firstOrFail();
    }

    /** Enters the result of the group match between two teams, whichever is at home. */
    private function play(string $home, string $away, int $homeGoals, int $awayGoals, ?int $homePens = null, ?int $awayPens = null): void
    {
        $match = GameMatch::query()
            ->where('tournament_id', $this->tournament->id)
            ->whereIn('home_entry_id', [$this->id($home), $this->id($away)])
            ->whereIn('away_entry_id', [$this->id($home), $this->id($away)])
            ->where('stage', MatchStage::Group)
            ->firstOrFail();

        $swap = $match->home_entry_id !== $this->id($home);
        [$h, $a, $hp, $ap] = $swap ? [$awayGoals, $homeGoals, $awayPens, $homePens] : [$homeGoals, $awayGoals, $homePens, $awayPens];

        $winner = match (true) {
            $h > $a => $match->home_entry_id,
            $h < $a => $match->away_entry_id,
            $hp !== null && $ap !== null => $hp > $ap ? $match->home_entry_id : $match->away_entry_id,
            default => null,
        };

        $match->update([
            'home_score' => $h, 'away_score' => $a,
            'home_penalties' => $hp, 'away_penalties' => $ap,
            'winner_entry_id' => $winner,
            'status' => MatchStatus::Finished,
        ]);
    }

    /** @return list<string> team names in table order */
    private function order(string $group): array
    {
        return (new GroupStandings($this->group($group)))->rows()
            ->map(fn (GroupStandingRow $row): string => $row->entry->team->name)
            ->values()
            ->all();
    }

    public function test_round_robin_pairs_everyone_once(): void
    {
        foreach ([3 => 3, 4 => 3, 5 => 5] as $teams => $kola) {
            $schedule = GroupDraw::roundRobin(range(1, $teams));
            $pairs = [];

            $this->assertCount($kola, $schedule);

            foreach ($schedule as $round) {
                $inRound = array_merge(...$round);
                $this->assertSame(count($inRound), count(array_unique($inRound)), 'nobody plays twice in a kolo');

                foreach ($round as [$a, $b]) {
                    $pairs[] = min($a, $b).'-'.max($a, $b);
                }
            }

            $this->assertCount($teams * ($teams - 1) / 2, array_unique($pairs));
            $this->assertCount(count($pairs), array_unique($pairs));
        }
    }

    public function test_random_draw_makes_even_groups_and_the_schedule(): void
    {
        $this->newTournament(...array_map(fn (int $n): string => "T{$n}", range(1, 14)));

        $groups = (new GroupDraw($this->tournament, new Randomizer(new Mt19937(3))))->drawRandom(4, 2);

        $this->assertSame(['A', 'B', 'C', 'D'], $groups->pluck('name')->all());
        $this->assertSame([4, 4, 3, 3], $groups->map(fn (TournamentGroup $g): int => $g->registrations()->count())->all());
        $this->assertSame(0, $this->tournament->registrations()->whereNull('group_id')->count());

        $matches = GameMatch::query()->where('tournament_id', $this->tournament->id)->orderBy('match_no')->get();
        $this->assertCount(6 + 6 + 3 + 3, $matches);
        $this->assertSame(range(1, 18), $matches->pluck('match_no')->all());

        // Kolo 1 of every group first, then kolo 2...
        $rounds = $matches->pluck('round')->all();
        $sorted = $rounds;
        sort($sorted);
        $this->assertSame($sorted, $rounds);
        $this->assertSame(TournamentStatus::InProgress, $this->tournament->refresh()->status);
    }

    public function test_manual_draw_is_checked(): void
    {
        $this->newTournament('A1', 'A2', 'A3', 'B1', 'B2', 'B3');

        $invalid = [
            'team missing' => [['A' => ['A1', 'A2', 'A3'], 'B' => ['B1', 'B2']], 1],
            'team twice' => [['A' => ['A1', 'A2', 'A3'], 'B' => ['B1', 'B2', 'A1']], 1],
            'too many go through' => [['A' => ['A1', 'A2', 'A3'], 'B' => ['B1', 'B2', 'B3']], 3],
            'one group' => [['A' => ['A1', 'A2', 'A3', 'B1', 'B2', 'B3']], 1],
        ];

        foreach ($invalid as $case => [$groups, $advance]) {
            try {
                $this->drawGroups($groups, $advance);
                $this->fail("Accepted: {$case}");
            } catch (DrawException) {
                $this->assertSame(0, TournamentGroup::count(), $case);
            }
        }

        $this->drawGroups(['A' => ['A1', 'A2', 'A3'], 'B' => ['B1', 'B2', 'B3']], 1);

        $this->expectException(DrawException::class);
        $this->drawGroups(['A' => ['A1', 'A2', 'A3'], 'B' => ['B1', 'B2', 'B3']], 1);
    }

    public function test_head_to_head_comes_before_goal_difference(): void
    {
        $this->newTournament('A', 'B', 'C', 'D', 'X1', 'X2', 'X3');
        $this->drawGroups(['A' => ['A', 'B', 'C', 'D'], 'B' => ['X1', 'X2', 'X3']], 2);

        $this->play('B', 'A', 1, 0);
        $this->play('A', 'C', 9, 0);
        $this->play('A', 'D', 9, 0);
        $this->play('B', 'C', 0, 1);
        $this->play('B', 'D', 1, 0);
        $this->play('C', 'D', 0, 2);

        // A and B 6 points, A much better goal difference, but B won the match between them.
        $this->assertSame(['B', 'A', 'D', 'C'], $this->order('A'));
    }

    public function test_penalties_decide_between_two_equal_teams(): void
    {
        $this->newTournament('A', 'B', 'C', 'X1', 'X2', 'X3');
        $this->drawGroups(['A' => ['A', 'B', 'C'], 'B' => ['X1', 'X2', 'X3']], 1);

        $this->play('A', 'B', 1, 1, 3, 4); // B wins on penalties
        $this->play('A', 'C', 5, 0);
        $this->play('B', 'C', 1, 0);

        // A and B 4 points, A better goal difference, but B won the penalties (čl. 10.13).
        $this->assertSame(['B', 'A', 'C'], $this->order('A'));
    }

    public function test_full_tie_on_the_line_needs_a_decision(): void
    {
        $this->newTournament('A', 'B', 'C', 'X1', 'X2', 'X3');
        $this->drawGroups(['A' => ['A', 'B', 'C'], 'B' => ['X1', 'X2', 'X3']], 1);

        // A, B, C each win one 1:0 — equal on every rule.
        $this->play('A', 'B', 1, 0);
        $this->play('B', 'C', 1, 0);
        $this->play('C', 'A', 1, 0);
        $this->play('X1', 'X2', 1, 0);
        $this->play('X1', 'X3', 1, 0);
        $this->play('X2', 'X3', 1, 0);

        $rows = (new GroupStandings($this->group('A')))->rows();
        $this->assertTrue($rows->every(fn (GroupStandingRow $row): bool => $row->tied()));

        try {
            (new KnockoutDraw($this->tournament))->drawRandom();
            $this->fail('Drew with an undecided group.');
        } catch (DrawException) {
            $this->assertSame(0, GameMatch::query()->where('stage', MatchStage::Final)->count());
        }

        (new GroupStage($this->tournament))->decide($this->group('A'), [$this->id('C'), $this->id('A'), $this->id('B')]);

        $final = (new KnockoutDraw($this->tournament))->drawRandom();
        $this->assertEqualsCanonicalizing([$this->id('C'), $this->id('X1')], [$final[0]->home_entry_id, $final[0]->away_entry_id]);
    }

    public function test_only_tied_teams_can_swap_places(): void
    {
        $this->newTournament('A', 'B', 'C', 'X1', 'X2', 'X3');
        $this->drawGroups(['A' => ['A', 'B', 'C'], 'B' => ['X1', 'X2', 'X3']], 1);
        $this->play('A', 'B', 2, 0);
        $this->play('A', 'C', 2, 0);
        $this->play('B', 'C', 2, 0);
        $this->play('X1', 'X2', 1, 0);
        $this->play('X1', 'X3', 1, 0);
        $this->play('X2', 'X3', 1, 0);

        $this->expectException(DrawException::class);
        (new GroupStage($this->tournament))->decide($this->group('A'), [$this->id('B'), $this->id('A'), $this->id('C')]);
    }

    public function test_one_team_per_group_goes_straight_to_the_final_and_scores_like_gata(): void
    {
        $this->newTournament('A1', 'A2', 'A3', 'B1', 'B2', 'B3');
        $this->drawGroups(['A' => ['A1', 'A2', 'A3'], 'B' => ['B1', 'B2', 'B3']], 1);
        $this->play('A1', 'A2', 2, 0);
        $this->play('A1', 'A3', 2, 0);
        $this->play('A2', 'A3', 2, 0);
        $this->play('B1', 'B2', 2, 0);
        $this->play('B1', 'B3', 2, 0);
        $this->play('B3', 'B2', 2, 0);

        $matches = (new KnockoutDraw($this->tournament))->drawRandom();

        $this->assertCount(1, $matches);
        $this->assertSame(MatchStage::Final, $matches[0]->stage);
        $this->assertSame(1, $this->entries['A1']->refresh()->group_position);
        $this->assertSame(3, $this->entries['A3']->refresh()->group_position);

        $matches[0]->update([
            'home_score' => 1, 'away_score' => 0,
            'winner_entry_id' => $matches[0]->home_entry_id,
            'status' => MatchStatus::Finished,
        ]);
        $this->tournament->refresh()->update(['status' => TournamentStatus::Submitted]);
        $this->approve();

        // Group win counts two rounds: winner 15, runner-up 7 (Gata, Tržac 2026).
        $points = $this->tournament->registrations()->orderBy('placement')->limit(2)->pluck('points')->all();
        $this->assertSame([15, 7], array_map('intval', $points));
    }

    public function test_crosswise_pairs_after_two_groups(): void
    {
        $this->newTournament('A1', 'A2', 'A3', 'A4', 'B1', 'B2', 'B3', 'B4');
        $this->drawGroups(['A' => ['A1', 'A2', 'A3', 'A4'], 'B' => ['B1', 'B2', 'B3', 'B4']], 2);

        foreach (['A', 'B'] as $g) {
            // 1 beats everyone, 2 beats 3 and 4, 3 beats 4.
            foreach ([[1, 2], [1, 3], [1, 4], [2, 3], [2, 4], [3, 4]] as [$x, $y]) {
                $this->play("{$g}{$x}", "{$g}{$y}", 1, 0);
            }
        }

        $matches = (new KnockoutDraw($this->tournament))->drawCrossGroups();

        $this->assertSame([[$this->id('A1'), $this->id('B2')], [$this->id('B1'), $this->id('A2')]], $matches
            ->map(fn (GameMatch $m): array => [$m->home_entry_id, $m->away_entry_id])->all());
        $this->assertTrue($matches->every(fn (GameMatch $m): bool => $m->stage === MatchStage::Knockout && $m->round === 1));
    }

    public function test_knockout_waits_for_the_group_results(): void
    {
        $this->newTournament('A1', 'A2', 'A3', 'B1', 'B2', 'B3');
        $this->drawGroups(['A' => ['A1', 'A2', 'A3'], 'B' => ['B1', 'B2', 'B3']], 1);
        $this->play('A1', 'A2', 2, 0);

        $this->expectException(DrawException::class);
        (new KnockoutDraw($this->tournament))->drawRandom();
    }

    public function test_an_awarded_result_cancels_all_matches_of_the_team_that_lost_it(): void
    {
        $this->newTournament('A', 'B', 'C', 'X1', 'X2', 'X3');
        $this->drawGroups(['A' => ['A', 'B', 'C'], 'B' => ['X1', 'X2', 'X3']], 1);
        $this->play('C', 'B', 5, 0); // C beat B, then did not come to play A
        $this->play('A', 'C', 3, 0);
        $this->play('B', 'A', 1, 0);
        GameMatch::query()
            ->where('winner_entry_id', $this->id('A'))
            ->update(['result_type' => MatchResultType::Forfeit]);

        // Only B–A counts. With all matches everybody has 3 points and C would be first on goals.
        $this->assertSame(['B', 'A', 'C'], $this->order('A'));
        $last = (new GroupStandings($this->group('A')))->rows()->last();
        $this->assertTrue($last?->annulled);
        $this->assertSame([0, 0], [$last->played, $last->points]);
    }

    public function test_disqualified_team_and_its_matches_are_left_out(): void
    {
        $this->newTournament('A', 'B', 'C', 'X1', 'X2', 'X3');
        $this->drawGroups(['A' => ['A', 'B', 'C'], 'B' => ['X1', 'X2', 'X3']], 1);
        $this->play('C', 'A', 5, 0);
        $this->play('C', 'B', 5, 0);
        $this->play('A', 'B', 1, 0);
        $this->entries['C']->update(['status' => RegistrationStatus::Disqualified]);

        $this->assertSame(['A', 'B'], $this->order('A'));
        $this->assertSame(3, (new GroupStandings($this->group('A')))->rows()->first()?->points);
    }
}
