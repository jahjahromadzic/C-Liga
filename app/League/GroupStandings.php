<?php

namespace App\League;

use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Models\GameMatch;
use App\Models\TournamentGroup;
use App\Models\TournamentTeam;
use Illuminate\Support\Collection;

/**
 * Group table (bod sistem) — docs/LEAGUE_RULES.md, section 4.
 *
 * Win 3, draw 1, loss 0. A draw goes to 6 m penalties, which only decide the order.
 * Order: points → head-to-head points among the tied teams → penalties won against them
 * (čl. 10.13) → goal difference → goals scored. Still equal: marked as tied, the admin decides
 * (earlier years, lots). A disqualified team and all its matches are left out. A team that lost a
 * match by an awarded result stays in the table, last, but none of its matches count (čl. 6.13).
 * A team that never came is behind everybody else.
 */
final class GroupStandings
{
    private const int WIN = 3;

    private const int DRAW = 1;

    public function __construct(private readonly TournamentGroup $group) {}

    /** @return Collection<int, GroupStandingRow> ordered by position */
    public function rows(): Collection
    {
        $entries = $this->group->registrations()
            ->with('team')
            ->where('status', '!=', RegistrationStatus::Disqualified)
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $matches = GameMatch::query()
            ->where('group_id', $this->group->id)
            // Also a match that is being corrected: until then its old result counts.
            ->where(fn ($query) => $query
                ->where('status', MatchStatus::Finished)
                ->orWhere(fn ($query) => $query->where('status', MatchStatus::InProgress)->whereNotNull('winner_entry_id')))
            ->whereIn('home_entry_id', $entries->keys())
            ->whereIn('away_entry_id', $entries->keys())
            ->get();

        $annulled = $this->annulled($matches);
        $matches = $matches->reject(fn (GameMatch $match): bool => in_array($match->home_entry_id, $annulled, true)
            || in_array($match->away_entry_id, $annulled, true));

        $ids = $entries->keys()->map(fn ($id): int => (int) $id)->all();
        $stats = $this->stats($ids, $matches);

        // Teams with equal points are compared among themselves (head-to-head).
        $byPoints = [];
        foreach ($ids as $id) {
            $byPoints[$stats[$id]['points']][] = $id;
        }

        $keys = [];
        foreach ($byPoints as $block) {
            $mini = $this->stats($block, $matches->filter(
                fn (GameMatch $match): bool => in_array($match->home_entry_id, $block, true)
                    && in_array($match->away_entry_id, $block, true),
            ));

            foreach ($block as $id) {
                $keys[$id] = [
                    $entries->get($id)?->status->tookPart() ? 1 : 0,
                    in_array($id, $annulled, true) ? 0 : 1,
                    $stats[$id]['points'],
                    $mini[$id]['points'],
                    $mini[$id]['penalties'],
                    $stats[$id]['for'] - $stats[$id]['against'],
                    $stats[$id]['for'],
                ];
            }
        }

        usort($ids, fn (int $a, int $b): int => $keys[$b] <=> $keys[$a] ?: $a <=> $b);

        return collect($ids)->values()->map(function (int $id, int $index) use ($ids, $keys, $stats, $entries, $annulled): GroupStandingRow {
            $entry = $entries->get($id);
            assert($entry instanceof TournamentTeam);

            $previous = $ids[$index - 1] ?? null;
            $next = $ids[$index + 1] ?? null;

            return new GroupStandingRow(
                entry: $entry,
                position: $index + 1,
                played: $stats[$id]['played'],
                won: $stats[$id]['won'],
                drawn: $stats[$id]['drawn'],
                lost: $stats[$id]['lost'],
                goalsFor: $stats[$id]['for'],
                goalsAgainst: $stats[$id]['against'],
                points: $stats[$id]['points'],
                tiedWithNext: $next !== null && $keys[$next] === $keys[$id],
                tiedWithPrevious: $previous !== null && $keys[$previous] === $keys[$id],
                annulled: in_array($id, $annulled, true),
            );
        });
    }

    /**
     * Teams that lost a match of this group by an awarded result: did not come or gave it up.
     *
     * @param  Collection<int, GameMatch>  $matches
     * @return list<int>
     */
    private function annulled(Collection $matches): array
    {
        $losers = $matches
            ->filter(fn (GameMatch $match): bool => $match->isForfeit())
            ->map(fn (GameMatch $match): int => (int) ($match->winner_entry_id === $match->home_entry_id
                ? $match->away_entry_id
                : $match->home_entry_id));

        return array_values($losers->unique()->all());
    }

    /**
     * @param  array<int, int>  $ids
     * @param  Collection<int, GameMatch>  $matches
     * @return array<int, array{played: int, won: int, drawn: int, lost: int, for: int, against: int, points: int, penalties: int}>
     */
    private function stats(array $ids, Collection $matches): array
    {
        /** @var array<int, array{played: int, won: int, drawn: int, lost: int, for: int, against: int, points: int, penalties: int}> $stats */
        $stats = [];
        foreach ($ids as $id) {
            $stats[$id] = self::emptyRow();
        }

        foreach ($matches as $match) {
            $home = (int) $match->home_entry_id;
            $away = (int) $match->away_entry_id;

            if (! isset($stats[$home], $stats[$away])) {
                continue;
            }

            $homeGoals = (int) $match->home_score;
            $awayGoals = (int) $match->away_score;

            foreach ([[$home, $homeGoals, $awayGoals], [$away, $awayGoals, $homeGoals]] as [$id, $for, $against]) {
                $row = $stats[$id] ?? self::emptyRow();
                $row['played']++;
                $row['for'] += $for;
                $row['against'] += $against;

                if ($for > $against) {
                    $row['won']++;
                    $row['points'] += self::WIN;
                } elseif ($for < $against) {
                    $row['lost']++;
                } else {
                    $row['drawn']++;
                    $row['points'] += self::DRAW;
                }

                $stats[$id] = $row;
            }

            // Draw decided by 6 m penalties (čl. 4.13, 10.13).
            if ($homeGoals === $awayGoals && $match->home_penalties !== null && $match->away_penalties !== null
                && $match->home_penalties !== $match->away_penalties) {
                $winner = $match->home_penalties > $match->away_penalties ? $home : $away;
                $row = $stats[$winner] ?? self::emptyRow();
                $row['penalties']++;
                $stats[$winner] = $row;
            }
        }

        return $stats;
    }

    /** @return array{played: int, won: int, drawn: int, lost: int, for: int, against: int, points: int, penalties: int} */
    private static function emptyRow(): array
    {
        return ['played' => 0, 'won' => 0, 'drawn' => 0, 'lost' => 0, 'for' => 0, 'against' => 0, 'points' => 0, 'penalties' => 0];
    }
}
