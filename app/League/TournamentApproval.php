<?php

namespace App\League;

use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Approving a tournament stores each entry's placing, rounds won and points as a snapshot
 * (docs/LEAGUE_RULES.md, 1.8). Only approved tournaments count in the league table.
 * Reopening removes the snapshot; then the tournament can be returned to the delegate, corrected
 * and approved again.
 */
final class TournamentApproval
{
    /**
     * @param  int|null  $thirdPlaceEntryId  required when there was no match for 3rd place
     *                                       and two teams lost in the semi-final round
     */
    public function approve(Tournament $tournament, User $approver, ?int $thirdPlaceEntryId = null): void
    {
        if ($tournament->status !== TournamentStatus::Submitted) {
            throw new ApprovalException('Odobriti se može samo predan turnir.');
        }

        $unfinished = $tournament->matches()
            ->whereNotIn('status', [MatchStatus::Finished, MatchStatus::Cancelled])
            ->count();

        if ($unfinished > 0) {
            throw new ApprovalException("Turnir ima {$unfinished} neodigranih utakmica.");
        }

        $hasFinal = $tournament->matches()
            ->where('stage', MatchStage::Final)
            ->where('status', MatchStatus::Finished)
            ->whereNotNull('winner_entry_id')
            ->exists();

        if (! $hasFinal) {
            throw new ApprovalException('Turnir nema odigrano finale s pobjednikom.');
        }

        // Checked when the delegate sent it, but the admin may have cleared something since.
        $missing = (new TournamentSubmission($tournament))->missing();

        if ($missing !== []) {
            throw new ApprovalException('Na kartonu nedostaje: '.implode(', ', $missing).'. Upišite to ili vratite turnir delegatu.');
        }

        $result = new TournamentResult($tournament);

        if ($thirdPlaceEntryId === null && count($result->thirdPlaceCandidates()) > 1) {
            throw new ApprovalException('Nije bilo utakmice za 3. mjesto: izaberite trećeplasiranu ekipu.');
        }

        try {
            $results = $result->calculate($thirdPlaceEntryId);
        } catch (InvalidArgumentException) {
            throw new ApprovalException('Izabrana ekipa nije izgubila u polufinalu.');
        }

        DB::transaction(function () use ($tournament, $approver, $results): void {
            foreach ($results as $entryResult) {
                $entryResult->entry->update([
                    'placement' => $entryResult->placement,
                    'round_reached' => $entryResult->roundsWon, // rounds won, byes and groups included
                    'points' => $entryResult->points,
                ]);
            }

            $tournament->forceFill([
                'status' => TournamentStatus::Approved,
                'approved_at' => now(),
                'approved_by' => $approver->id,
            ])->save();
        });
    }

    /** Before approving: the delegate can enter data again and then sends the card once more. */
    public function returnToDelegate(Tournament $tournament): void
    {
        if ($tournament->status !== TournamentStatus::Submitted) {
            throw new ApprovalException('Delegatu se može vratiti samo turnir koji je poslao, a nije odobren.');
        }

        $tournament->forceFill(['status' => TournamentStatus::InProgress, 'submitted_at' => null])->save();
    }

    public function reopen(Tournament $tournament): void
    {
        if ($tournament->status !== TournamentStatus::Approved) {
            throw new ApprovalException('Odobrenje se može poništiti samo odobrenom turniru.');
        }

        DB::transaction(function () use ($tournament): void {
            $tournament->registrations()->update([
                'placement' => null,
                'round_reached' => null,
                'points' => null,
            ]);

            $tournament->forceFill([
                'status' => TournamentStatus::Submitted,
                'approved_at' => null,
                'approved_by' => null,
            ])->save();
        });
    }
}
