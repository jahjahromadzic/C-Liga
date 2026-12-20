<?php

namespace App\League;

use App\Models\GameMatch;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;

/**
 * What the delegate draws next: one knockout round, or the extra round-1 matches of re-entries.
 */
final readonly class DrawRound
{
    /**
     * @param  Collection<int, TournamentTeam>  $entries  everyone who gets a place in this draw
     * @param  GameMatch|null  $byeToReplace  round-1 bye that becomes a match against a re-entry
     */
    public function __construct(
        public int $round,
        public Collection $entries,
        public bool $reentries = false,
        public ?GameMatch $byeToReplace = null,
    ) {}

    /** Two teams left: this draw is the final. */
    public function isFinal(): bool
    {
        return ! $this->reentries && $this->entries->count() === 2;
    }

    /** Odd number of teams: one goes through without playing. */
    public function needsBye(): bool
    {
        return $this->entries->count() % 2 === 1;
    }
}
