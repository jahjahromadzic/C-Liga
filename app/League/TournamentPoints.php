<?php

namespace App\League;

use App\Models\Season;
use InvalidArgumentException;

/**
 * League points a team earns at one tournament (bodovi s turnira).
 *
 * Rules: docs/LEAGUE_RULES.md, section 1 (Propozicije 2026, čl. 2.6, 3.6, 4.6, 6.6, 17.6).
 *
 * Points = participation + first advance × (1 + 2 + 4 + … for every round won):
 *   rounds won  0  1  2   3   4   5    6
 *   points      1  3  7  15  31  63  127
 *
 * A bye counts as a round won. A group stage where only one team per group goes through
 * counts as two rounds won for the group winner; the caller passes the total.
 */
final class TournamentPoints
{
    public function __construct(
        private readonly int $participationPoints,
        private readonly int $firstAdvancePoints,
        private readonly float $thirdPlaceBonusRatio,
    ) {}

    /** Use the rules of a season (defaults from Propozicije 2026 when a rule is not set). */
    public static function forSeason(Season $season): self
    {
        return new self(
            participationPoints: (int) $season->rule('participation_points'),
            firstAdvancePoints: (int) $season->rule('first_advance_points'),
            thirdPlaceBonusRatio: (float) $season->rule('third_place_bonus_ratio'),
        );
    }

    /**
     * @param  int  $roundsWon  rounds the team won at this tournament, byes included
     * @param  bool  $thirdPlace  the team finished third (čl. 3.6, 14.6)
     * @param  bool  $reentry  this is a re-entry (dodatna prijava, čl. 6.6): always 0 points
     * @param  bool  $disqualified  the team was disqualified (DISKV.): always 0 points
     */
    public function calculate(
        int $roundsWon,
        bool $thirdPlace = false,
        bool $reentry = false,
        bool $disqualified = false,
    ): int {
        if ($roundsWon < 0) {
            throw new InvalidArgumentException('Rounds won cannot be negative.');
        }

        if ($reentry || $disqualified) {
            return 0;
        }

        $points = $this->participationPoints + $this->advancePoints($roundsWon);

        if ($thirdPlace && $roundsWon > 0) {
            // Third place adds a part (half) of the points earned in the last won round.
            $lastRound = $this->firstAdvancePoints * (1 << ($roundsWon - 1));
            $points += (int) round($lastRound * $this->thirdPlaceBonusRatio);
        }

        return $points;
    }

    /** 2 + 4 + 8 + … for the given number of rounds won. */
    private function advancePoints(int $roundsWon): int
    {
        return $this->firstAdvancePoints * ((1 << $roundsWon) - 1);
    }
}
