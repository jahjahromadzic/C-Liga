<?php

namespace App\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentStatus;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Takes back the last draw so it can be made again (e.g. a pair was entered wrong) —
 * docs/LEAGUE_RULES.md, section 13.
 *
 * - Always only the last draw: a knockout round, the matches of re-entries, or the groups.
 * - Possible until the first match of that draw starts.
 * - The teams, their players and the results of earlier rounds stay. After the first draw is
 *   taken back, the system (knockout or groups) is chosen again and teams can be changed.
 */
final readonly class DrawUndo
{
    public function __construct(private Tournament $tournament) {}

    /**
     * The draw that can be taken back now; null when there is none or its matches have started.
     *
     * @return array{title: string, groups: bool, matches: int}|null
     */
    public function available(): ?array
    {
        $matches = $this->lastDraw();

        if (! $this->isOpen($this->tournament) || ! $this->notStarted($matches)) {
            return null;
        }

        $first = $matches->firstOrFail();

        return [
            'title' => match (true) {
                $first->stage === MatchStage::Group => 'Grupe',
                $matches->contains(fn (GameMatch $match): bool => $match->stage === MatchStage::Final) => 'Finale',
                $this->hasReentry($first) => 'Dodatne prijave, 1. krug',
                default => (new RoundNames($this->tournament))->of($first),
            },
            'groups' => $first->stage === MatchStage::Group,
            'matches' => $matches->reject(fn (GameMatch $match): bool => $match->isBye())->count(),
        ];
    }

    public function undo(): void
    {
        DB::transaction(function (): void {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();

            if (! $this->isOpen($tournament)) {
                throw new DrawException('Turnir je predan, pa se žrijeb više ne može ponoviti.');
            }

            $matches = $this->lastDraw();

            if ($matches->isEmpty()) {
                throw new DrawException('Nema žrijeba koji se može ponoviti.');
            }

            if (! $this->notStarted($matches)) {
                throw new DrawException('Žrijeb se može ponoviti samo dok nije počela nijedna njegova utakmica.');
            }

            foreach ($matches as $match) {
                $this->remove($match);
            }

            if ($matches->firstOrFail()->stage === MatchStage::Group) {
                $tournament->registrations()->update(['group_id' => null, 'group_position' => null]);
                $tournament->groups()->delete();
            }

            // Back to where it was before the first draw.
            if (! $tournament->matches()->exists()) {
                $tournament->update(['status' => TournamentStatus::Planned]);
            }

            $this->tournament->setRawAttributes($tournament->getAttributes(), true);
        });
    }

    /** @return Collection<int, GameMatch> byes included */
    private function lastDraw(): Collection
    {
        $all = $this->tournament->matches()->with(['homeEntry', 'awayEntry'])->get();
        $knockout = $all->where('stage', '!==', MatchStage::Group);

        if ($knockout->isEmpty()) {
            return $all->values();
        }

        $last = $knockout->where('round', (int) $knockout->max('round'));
        $reentries = $last->filter(fn (GameMatch $match): bool => $this->hasReentry($match));

        // Re-entries are drawn after the rest of round 1. In later rounds they are teams like any other.
        return $last->first()?->round === 1 && $reentries->isNotEmpty() ? $reentries->values() : $last->values();
    }

    private function hasReentry(GameMatch $match): bool
    {
        return $match->round === 1
            && ($match->homeEntry?->is_reentry === true || $match->awayEntry?->is_reentry === true);
    }

    /** @param  Collection<int, GameMatch>  $matches */
    private function notStarted(Collection $matches): bool
    {
        $played = $matches->reject(fn (GameMatch $match): bool => $match->isBye());

        return $played->isNotEmpty()
            && $played->every(fn (GameMatch $match): bool => $match->status === MatchStatus::Scheduled);
    }

    private function remove(GameMatch $match): void
    {
        $home = $match->homeEntry;

        // The team that had the round-1 bye was drawn against a re-entry: it gets the bye back.
        if ($this->hasReentry($match) && $home instanceof TournamentTeam && ! $home->is_reentry) {
            $match->update([
                'away_entry_id' => null,
                'result_type' => MatchResultType::Bye,
                'winner_entry_id' => $home->id,
                'status' => MatchStatus::Finished,
            ]);

            return;
        }

        $match->delete();
    }

    private function isOpen(Tournament $tournament): bool
    {
        return in_array($tournament->status, [TournamentStatus::Planned, TournamentStatus::InProgress], true);
    }
}
