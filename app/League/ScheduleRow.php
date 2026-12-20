<?php

namespace App\League;

use App\Enums\MatchPublicStatus;
use App\Models\GameMatch;

/**
 * One match in the tournament day schedule, as guests see it.
 */
final readonly class ScheduleRow
{
    public function __construct(
        public GameMatch $match,
        /** 1, 2, 3... in playing order (byes are not listed). */
        public int $number,
        public MatchPublicStatus $status,
    ) {}

    /** The score is public only after the delegate finished the match (section 8). */
    public function showsScore(): bool
    {
        return $this->status === MatchPublicStatus::Finished;
    }
}
