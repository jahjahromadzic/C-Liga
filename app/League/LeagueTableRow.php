<?php

namespace App\League;

use App\Models\Team;

/**
 * One team's line in the league table.
 */
final readonly class LeagueTableRow
{
    /**
     * @param  array<int, int>  $placings  placement → how many times (1 => 2 means two wins)
     * @param  array<int, int>  $perTournament  tournament id → points earned there
     */
    public function __construct(
        public Team $team,
        public int $rank,
        public int $points,
        public int $tournamentPoints,
        public int $adjustmentPoints,
        public int $bonus,
        public int $participations,
        public array $placings,
        public array $perTournament,
        public int $goalsFor,
        public int $goalsAgainst,
        public bool $qualifiesForFinals,
    ) {}

    public function goalDifference(): int
    {
        return $this->goalsFor - $this->goalsAgainst;
    }
}
