<?php

namespace App\League;

use App\Enums\MatchPublicStatus;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Tournament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Playing order of one tournament (one pitch) — docs/LEAGUE_RULES.md, section 8.
 *
 * Status comes from the order, never from the clock: the first match that has not started
 * is "Slijedi". The delegate can move matches that have not started (e.g. a team is late).
 */
final class MatchSchedule
{
    /** match_no is unique per tournament, so a swap parks one match here for a moment (smallint max 32767). */
    private const int PARKING = 32000;

    public function __construct(private readonly Tournament $tournament) {}

    /** @return Collection<int, ScheduleRow> */
    public function rows(): Collection
    {
        $matches = $this->matches();
        $nextId = $matches->first(fn (GameMatch $match): bool => $match->status === MatchStatus::Scheduled)?->id;

        return $matches->values()->map(fn (GameMatch $match, int $index): ScheduleRow => new ScheduleRow(
            match: $match,
            number: $index + 1,
            status: match (true) {
                $match->status === MatchStatus::Finished, $match->isBeingCorrected() => MatchPublicStatus::Finished,
                $match->status === MatchStatus::InProgress => MatchPublicStatus::OnPitch,
                $match->status === MatchStatus::Cancelled => MatchPublicStatus::Cancelled,
                $match->id === $nextId => MatchPublicStatus::Next,
                default => MatchPublicStatus::Upcoming,
            },
        ));
    }

    /** Plays one match earlier: swaps it with the previous match that has not started. */
    public function moveUp(GameMatch $match): void
    {
        $this->move($match, earlier: true);
    }

    /** Plays one match later: swaps it with the next match that has not started. */
    public function moveDown(GameMatch $match): void
    {
        $this->move($match, earlier: false);
    }

    private function move(GameMatch $match, bool $earlier): void
    {
        DB::transaction(function () use ($match, $earlier): void {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();

            if ($tournament->status !== TournamentStatus::InProgress) {
                throw new MatchException('Redoslijed se mijenja samo dok se turnir igra.');
            }

            $waiting = $this->matches()
                ->filter(fn (GameMatch $m): bool => $m->status === MatchStatus::Scheduled)
                ->values();

            $index = $waiting->search(fn (GameMatch $m): bool => $m->id === $match->id);

            if ($index === false) {
                throw new MatchException('Pomjeriti se može samo utakmica koja još nije počela.');
            }

            $other = $waiting->get($earlier ? $index - 1 : $index + 1);

            if (! $other instanceof GameMatch) {
                throw new MatchException($earlier ? 'Ova utakmica je već prva na redu.' : 'Ova utakmica je već zadnja na redu.');
            }

            $current = $waiting->get($index);
            assert($current instanceof GameMatch);

            $a = (int) $current->match_no;
            $b = (int) $other->match_no;

            $current->update(['match_no' => self::PARKING]);
            $other->update(['match_no' => $a]);
            $current->update(['match_no' => $b]);

            $match->setRawAttributes($current->getAttributes(), true);
        });
    }

    /** @return Collection<int, GameMatch> real matches in playing order, byes left out */
    private function matches(): Collection
    {
        return GameMatch::query()
            ->with(['homeEntry.team', 'awayEntry.team'])
            ->where('tournament_id', $this->tournament->id)
            ->whereNotNull('away_entry_id')
            ->orderBy('match_no')
            ->get();
    }
}
