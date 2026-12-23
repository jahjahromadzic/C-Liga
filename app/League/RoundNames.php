<?php

namespace App\League;

use App\Enums\MatchStage;
use App\Models\GameMatch;
use App\Models\Tournament;

/**
 * Names of the knockout rounds, the same for guests and for the delegate. "Četvrtfinale" and
 * "Polufinale" by the number of teams: the league draws every round again, so 24 → 12 → 6 → 3
 * is possible. Round 1 of a cup has no such name, because more teams can still enter it again.
 */
final class RoundNames
{
    /** @var array<int, int>|null round → number of teams in it */
    private ?array $sizes = null;

    private ?bool $hasGroups = null;

    public function __construct(private readonly Tournament $tournament) {}

    public function of(GameMatch $match): string
    {
        return match ($match->stage) {
            MatchStage::Final => 'Finale',
            MatchStage::ThirdPlace => 'Za 3. mjesto',
            default => $this->knockout($match->round, $this->sizes()[$match->round] ?? 0),
        };
    }

    public function knockout(int $round, int $teams): string
    {
        if ($round === 1 && $this->tournament->isFinals()) {
            return 'Predkolo';
        }

        if ($round === 1 && ! $this->hasGroups()) {
            return '1. krug';
        }

        return match ($teams) {
            8 => 'Četvrtfinale',
            4 => 'Polufinale',
            default => "{$round}. krug",
        };
    }

    private function hasGroups(): bool
    {
        return $this->hasGroups ??= $this->tournament->groups()->exists();
    }

    /** @return array<int, int> */
    private function sizes(): array
    {
        if ($this->sizes === null) {
            $this->sizes = [];

            foreach ($this->tournament->matches()->where('stage', MatchStage::Knockout)->get() as $match) {
                $this->sizes[$match->round] = ($this->sizes[$match->round] ?? 0) + ($match->away_entry_id === null ? 1 : 2);
            }
        }

        return $this->sizes;
    }
}
