<?php

namespace App\League;

use App\Models\TournamentTeam;

/**
 * One team's line in a group table.
 */
final readonly class GroupStandingRow
{
    public function __construct(
        public TournamentTeam $entry,
        public int $position,
        public int $played,
        public int $won,
        public int $drawn,
        public int $lost,
        public int $goalsFor,
        public int $goalsAgainst,
        public int $points,
        /** Equal on every rule with the team right below: the admin decides (earlier years, lots). */
        public bool $tiedWithNext,
        public bool $tiedWithPrevious,
        /** Lost a match by an awarded result, so none of its matches count (čl. 6.13). */
        public bool $annulled = false,
    ) {}

    public function tied(): bool
    {
        return $this->tiedWithNext || $this->tiedWithPrevious;
    }

    public function goalDifference(): int
    {
        return $this->goalsFor - $this->goalsAgainst;
    }
}
