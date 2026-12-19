<?php

namespace App\League;

use App\Models\Player;

/**
 * One player's line in the top scorers list.
 */
final readonly class TopScorerRow
{
    public function __construct(
        public Player $player,
        public int $rank,
        public int $goals,
        public int $matches,
    ) {}
}
