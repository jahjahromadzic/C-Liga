<?php

namespace Tests\Unit\League;

use App\League\TournamentPoints;
use App\Models\Season;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Expected values come from "Ekipni poredak 2026" (see docs/LEAGUE_RULES.md, section 1).
 */
class TournamentPointsTest extends TestCase
{
    private function points(): TournamentPoints
    {
        return TournamentPoints::forSeason(new Season);
    }

    /** @return array<string, array{int, int}> */
    public static function ladder(): array
    {
        return [
            'lost round 1' => [0, 1],
            'lost round 2' => [1, 3],
            'lost round 3' => [2, 7],
            'lost round 4' => [3, 15],
            'lost round 5' => [4, 31],
            'lost round 6 (e.g. Marjanovac winner 63)' => [5, 63],
            'won 6 rounds (e.g. Gata winner 127)' => [6, 127],
        ];
    }

    #[DataProvider('ladder')]
    public function test_knockout_ladder(int $roundsWon, int $expected): void
    {
        $this->assertSame($expected, $this->points()->calculate($roundsWon));
    }

    /** @return array<string, array{int, int}> */
    public static function thirdPlace(): array
    {
        return [
            'Miostrah, Koprivski dani: 7 + 2' => [2, 9],
            'most tournaments: 15 + 4' => [3, 19],
            'Gata, Tržac, Kudići, Konjodor: 31 + 8' => [4, 39],
        ];
    }

    #[DataProvider('thirdPlace')]
    public function test_third_place_adds_half_of_the_last_round(int $roundsWon, int $expected): void
    {
        $this->assertSame($expected, $this->points()->calculate($roundsWon, thirdPlace: true));
    }

    public function test_re_entry_earns_no_points(): void
    {
        $this->assertSame(0, $this->points()->calculate(0, reentry: true));
        $this->assertSame(0, $this->points()->calculate(4, reentry: true));
    }

    public function test_disqualified_team_earns_no_points(): void
    {
        $this->assertSame(0, $this->points()->calculate(0, disqualified: true));
    }

    public function test_group_winner_counts_two_rounds(): void
    {
        // Gata 2026: round 1 won, group won (counts double) = 3 rounds won → 15.
        $this->assertSame(15, $this->points()->calculate(1 + 2));
    }

    public function test_season_rules_change_the_points(): void
    {
        $season = new Season(['rules' => [
            'participation_points' => 2,
            'first_advance_points' => 3,
            'third_place_bonus_ratio' => 0.5,
        ]]);

        $points = TournamentPoints::forSeason($season);

        $this->assertSame(2, $points->calculate(0));
        $this->assertSame(2 + 3 + 6, $points->calculate(2));
        $this->assertSame(2 + 3 + 6 + 3, $points->calculate(2, thirdPlace: true));
    }

    public function test_negative_rounds_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->points()->calculate(-1);
    }
}
