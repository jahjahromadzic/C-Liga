<?php

namespace App\League;

use App\Models\TournamentTeam;

/**
 * The calculated result of one registration (entry) at one tournament.
 */
final readonly class EntryResult
{
    public function __construct(
        public TournamentTeam $entry,
        public int $placement,
        public int $roundsWon,
        public bool $thirdPlace,
        public int $points,
        public int $goalsFor,
        public int $goalsAgainst,
    ) {}

    public function goalDifference(): int
    {
        return $this->goalsFor - $this->goalsAgainst;
    }
}
