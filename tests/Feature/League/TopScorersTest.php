<?php

namespace Tests\Feature\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\League\TopScorerRow;
use App\League\TopScorers;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\Player;
use App\Models\Season;
use App\Models\TournamentPlayer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, section 3.
 */
class TopScorersTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    /** @var array<string, Player> */
    private array $players = [];

    private function player(string $lastName, string $entry): void
    {
        $this->players[$lastName] = Player::create(['first_name' => 'Test', 'last_name' => $lastName]);

        TournamentPlayer::create([
            'tournament_team_id' => $this->entries[$entry]->id,
            'player_id' => $this->players[$lastName]->id,
        ]);
    }

    private function goal(GameMatch $match, string $lastName, string $entry, bool $ownGoal = false): void
    {
        Goal::create([
            'match_id' => $match->id,
            'player_id' => $this->players[$lastName]->id,
            'team_id' => $this->entries[$entry]->team_id,
            'is_own_goal' => $ownGoal,
        ]);
    }

    /** @return array<string, array{int, int}> last name → [goals, matches] */
    private function scorers(): array
    {
        return (new TopScorers(Season::firstOrFail()))->rows()
            ->mapWithKeys(fn (TopScorerRow $row): array => [$row->player->last_name => [$row->goals, $row->matches]])
            ->all();
    }

    public function test_counts_goals_of_approved_tournaments_only(): void
    {
        $this->tournament();
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->entry($name);
        }
        $this->player('Ahmić', 'A');
        $this->player('Begić', 'B');
        $this->player('Cerić', 'C');

        $semi1 = $this->win('A', 'B', 1, score: '2:1');
        $semi2 = $this->win('C', 'D', 1, score: '2:0');
        $final = $this->win('A', 'C', 2, MatchStage::Final, score: '1:0');

        $this->goal($semi1, 'Ahmić', 'A');
        $this->goal($semi1, 'Ahmić', 'A');
        $this->goal($semi1, 'Begić', 'B');
        $this->goal($semi2, 'Cerić', 'C');
        $this->goal($semi2, 'Cerić', 'C');
        $this->goal($final, 'Begić', 'A', ownGoal: true); // own goal: never for a scorer
        $this->approve(thirdPlace: 'B');

        // Goals in a tournament that is not approved do not count.
        $this->tournament();
        $this->entry('A');
        $this->entry('B');
        $this->player('Dedić', 'A');
        $unapproved = $this->win('A', 'B', 1, MatchStage::Final);
        $this->goal($unapproved, 'Dedić', 'A');

        $scorers = $this->scorers();

        // Ahmić and Cerić: 2 goals in 2 matches each → ordered by name.
        $this->assertSame(['Ahmić', 'Cerić', 'Begić'], array_keys($scorers));
        $this->assertSame([2, 2], $scorers['Ahmić']);
        $this->assertSame([1, 1], $scorers['Begić']);
        $this->assertArrayNotHasKey('Dedić', $scorers);
    }

    public function test_fewer_matches_wins_a_tie_and_forfeits_never_count(): void
    {
        $this->tournament();
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->entry($name);
        }
        $this->player('Ahmić', 'A');
        $this->player('Begić', 'B');
        $this->player('Dizdar', 'D');

        $semi1 = $this->win('A', 'B', 1, score: '3:2');
        $forfeit = $this->win('D', 'C', 1, score: '3:0');
        $forfeit->update(['result_type' => MatchResultType::Forfeit]);
        $final = $this->win('A', 'D', 2, MatchStage::Final, score: '1:0');

        $this->goal($semi1, 'Ahmić', 'A');
        $this->goal($final, 'Ahmić', 'A');   // Ahmić: 2 goals in 2 matches
        $this->goal($semi1, 'Begić', 'B');
        $this->goal($semi1, 'Begić', 'B');   // Begić: 2 goals in 1 match → ahead of Ahmić
        $this->goal($forfeit, 'Dizdar', 'D'); // par-forfe: never counts for a scorer
        $this->approve(thirdPlace: 'B');

        $scorers = $this->scorers();

        $this->assertSame(['Begić', 'Ahmić'], array_keys($scorers));
        $this->assertSame([2, 1], $scorers['Begić']);
        $this->assertSame([2, 2], $scorers['Ahmić']);
        $this->assertArrayNotHasKey('Dizdar', $scorers);
    }
}
