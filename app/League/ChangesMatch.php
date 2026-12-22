<?php

namespace App\League;

use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Tournament;
use Illuminate\Support\Facades\DB;

/** Shared by the classes that change a match on the tournament day. */
trait ChangesMatch
{
    private function ensureOpen(GameMatch $match): void
    {
        if ($match->isBye() || ! in_array($match->status, [MatchStatus::Scheduled, MatchStatus::InProgress], true)) {
            throw new MatchException('Rezultat se može upisati samo za utakmicu koja nije završena.');
        }
    }

    /**
     * Runs the change with the tournament locked, so a result and a draw never cross.
     *
     * @param  callable(GameMatch): void  $change
     */
    private function locked(GameMatch $match, callable $change): void
    {
        DB::transaction(function () use ($match, $change): void {
            $tournament = Tournament::query()->whereKey($match->tournament_id)->lockForUpdate()->firstOrFail();

            if ($tournament->status !== TournamentStatus::InProgress) {
                throw new MatchException('Rezultati se unose samo dok se turnir igra.');
            }

            $fresh = GameMatch::query()->whereKey($match->id)->firstOrFail();
            $change($fresh);
            $match->setRawAttributes($fresh->getAttributes(), true);
        });
    }
}
