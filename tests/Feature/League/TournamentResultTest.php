<?php

namespace Tests\Feature\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentType;
use App\League\EntryResult;
use App\League\TournamentResult;
use App\Models\GameMatch;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Each test builds a small tournament with a known outcome and checks every entry.
 * Rules: docs/LEAGUE_RULES.md, section 1.
 */
class TournamentResultTest extends TestCase
{
    use RefreshDatabase;

    private Tournament $tournament;

    /** @var array<string, TournamentTeam> */
    private array $entries = [];

    private int $matchNo = 0;

    private function tournament(TournamentType $type = TournamentType::Regular, TournamentFormat $format = TournamentFormat::Knockout): void
    {
        $season = Season::create(['year' => 2027, 'name' => 'C-Liga 2027', 'status' => 'active']);

        $this->tournament = Tournament::create([
            'season_id' => $season->id,
            'ordinal' => 1,
            'type' => $type,
            'format' => $format,
            'name' => 'Test Cup',
            'location' => 'Cazin',
            'starts_on' => '2027-06-11',
            'ends_on' => '2027-06-13',
        ]);
    }

    private function entry(string $name, ?string $reentryOf = null, RegistrationStatus $status = RegistrationStatus::Registered, ?TournamentGroup $group = null): void
    {
        $team = Team::firstOrCreate(['name' => $name]);

        $this->entries[$reentryOf === null ? $name : $name.'*'] = TournamentTeam::create([
            'tournament_id' => $this->tournament->id,
            'team_id' => $team->id,
            'group_id' => $group?->id,
            'is_reentry' => $reentryOf !== null,
            'reentry_of_id' => $reentryOf !== null ? $this->entries[$reentryOf]->id : null,
            'status' => $status,
        ]);
    }

    /** A played match; the first entry wins with the given score. */
    private function win(string $winner, string $loser, int $round, MatchStage $stage = MatchStage::Knockout, string $score = '2:1', ?TournamentGroup $group = null): void
    {
        [$winnerGoals, $loserGoals] = array_map('intval', explode(':', $score));

        GameMatch::create([
            'tournament_id' => $this->tournament->id,
            'group_id' => $group?->id,
            'stage' => $stage,
            'round' => $round,
            'match_no' => ++$this->matchNo,
            'home_entry_id' => $this->entries[$winner]->id,
            'away_entry_id' => $this->entries[$loser]->id,
            'home_score' => $winnerGoals,
            'away_score' => $loserGoals,
            'result_type' => MatchResultType::Played,
            'winner_entry_id' => $this->entries[$winner]->id,
            'status' => MatchStatus::Finished,
        ]);
    }

    private function bye(string $entry, int $round): void
    {
        GameMatch::create([
            'tournament_id' => $this->tournament->id,
            'stage' => MatchStage::Knockout,
            'round' => $round,
            'match_no' => ++$this->matchNo,
            'home_entry_id' => $this->entries[$entry]->id,
            'away_entry_id' => null,
            'result_type' => MatchResultType::Bye,
            'winner_entry_id' => $this->entries[$entry]->id,
            'status' => MatchStatus::Finished,
        ]);
    }

    /**
     * @param  Collection<int, EntryResult>  $results
     * @return array<string, array{int, int}> name → [placement, points]
     */
    private function table(Collection $results): array
    {
        $names = array_flip(array_map(fn (TournamentTeam $entry): int => $entry->id, $this->entries));

        return $results->mapWithKeys(fn (EntryResult $result): array => [
            $names[$result->entry->id] => [$result->placement, $result->points],
        ])->all();
    }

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
