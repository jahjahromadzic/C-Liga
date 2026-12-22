<?php

namespace App\League;

use App\Enums\CardType;
use App\Enums\ChargeStatus;
use App\Enums\MatchStatus;
use App\Models\Card;
use App\Models\GameMatch;
use App\Models\Goal;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;

/**
 * Goals and cards of one match, entered one by one (zapisnik) — docs/LEAGUE_RULES.md, section 11.
 *
 * - The score is the number of goals entered, so the result and the scorers always agree.
 * - Every entry gets the next number in the match; undo() removes the highest one.
 * - $seen is the last number the delegate's screen showed. When it does not match, the entry was
 *   already saved (weak signal, pressed twice) or somebody else entered something: nothing is
 *   added and the screen shows the current state.
 * - Second yellow in the same match = red (section 6). It is worked out, not stored as a red card.
 * - A player who was sent off gets no more goals or cards.
 * - A match starts only when no other match is on the pitch, both teams have paid their red
 *   cards (čl. 10.16) and have enough players who may play (čl. 7.11).
 */
final class MatchSheet
{
    use ChangesMatch;

    public function __construct(
        private readonly GameMatch $match,
        private readonly User $user,
    ) {}

    public function start(): void
    {
        $this->locked($this->match, function (GameMatch $match): void {
            $this->ensureCanStart($match);
            (new MatchResult)->start($match);
        });
    }

    /** Why a scheduled match cannot start yet, in words for the delegate; null when it can. */
    public static function startProblem(GameMatch $match): ?string
    {
        $tournament = $match->tournament()->firstOrFail();
        $other = $tournament->matches()
            ->where('status', MatchStatus::InProgress)
            ->whereKeyNot($match->id)
            ->first();

        if ($other !== null) {
            return "Prvo završi utakmicu koja je na terenu: {$other->homeEntry?->displayName()} – {$other->awayEntry?->displayName()}.";
        }

        $discipline = new Discipline($match);
        $owing = array_map(fn (TournamentTeam $entry): string => $entry->displayName(), $discipline->teamsOwing());

        if ($owing !== []) {
            return 'Neplaćen crveni karton: '.implode(', ', $owing).'. Ekipa može igrati tek kad se kazna plati.';
        }

        $minimum = (int) $tournament->season()->firstOrFail()->rule('min_players_to_start');
        $short = [];

        foreach ([$match->homeEntry, $match->awayEntry] as $entry) {
            if ($entry !== null && $entry->players()->count() - count($discipline->unavailable($entry)) < $minimum) {
                $short[] = $entry->displayName();
            }
        }

        return $short === []
            ? null
            : "Za početak utakmice ekipa mora imati najmanje {$minimum} igrača koji smiju igrati. Premalo ih ima: ".implode(', ', $short).'.';
    }

    /** A goal for the team; without a player it is an own goal of the opponent or the scorer is unknown. */
    public function addGoal(int $entryId, ?int $playerId, bool $ownGoal, int $seen): void
    {
        $this->locked($this->match, function (GameMatch $match) use ($entryId, $playerId, $ownGoal, $seen): void {
            $entry = $this->prepare($match, $entryId, $seen);

            if ($playerId !== null) {
                $this->ensureMayPlay($match, $entry, $playerId);
            }

            Goal::create([
                'match_id' => $match->id,
                'team_id' => $entry->team_id,
                'player_id' => $ownGoal ? null : $playerId,
                'is_own_goal' => $ownGoal,
                'entry_no' => $seen + 1,
            ]);
        });
    }

    public function addCard(int $entryId, int $playerId, CardType $type, int $seen): void
    {
        $this->locked($this->match, function (GameMatch $match) use ($entryId, $playerId, $type, $seen): void {
            $entry = $this->prepare($match, $entryId, $seen);
            $this->ensureMayPlay($match, $entry, $playerId);

            Card::create([
                'match_id' => $match->id,
                'team_id' => $entry->team_id,
                'player_id' => $playerId,
                'type' => $type,
                'entry_no' => $seen + 1,
            ]);

            (new Discipline($match))->updateFine($playerId, $entry->team_id, $this->user);
        });
    }

    public function undo(int $seen): void
    {
        $this->locked($this->match, function (GameMatch $match) use ($seen): void {
            $this->ensureOpen($match);
            $this->ensureCurrent($match, $seen);

            $last = self::lastEntry($match);

            if ($last === null) {
                throw new MatchException('Nema šta da se poništi.');
            }

            $last->delete();

            if ($last instanceof Card) {
                (new Discipline($match))->updateFine($last->player_id, $last->team_id, $this->user);
            }
        });
    }

    /** The red card fine was paid at the tournament (čl. 5.3). */
    public function payFine(int $chargeId): void
    {
        $this->locked($this->match, function (GameMatch $match) use ($chargeId): void {
            $charge = (new Discipline($match))->fines()->firstWhere('id', $chargeId);

            if ($charge === null) {
                throw new MatchException('Ova kazna je već plaćena.');
            }

            $charge->update(['status' => ChargeStatus::Paid, 'paid_at' => now(), 'received_by' => $this->user->id]);
        });
    }

    /** Ends the match with the goals entered so far; a draw needs the penalties. */
    public function finish(?int $homePenalties, ?int $awayPenalties, int $seen): void
    {
        $this->locked($this->match, function (GameMatch $match) use ($homePenalties, $awayPenalties, $seen): void {
            $this->ensureCurrent($match, $seen);
            $this->ensureCanStart($match);
            [$home, $away] = self::score($match);

            (new MatchResult)->finish($match, $home, $away, $homePenalties, $awayPenalties);
        });
    }

    /** @return array{int, int} goals entered so far: home, away */
    public static function score(GameMatch $match): array
    {
        return [
            $match->goals()->where('team_id', $match->homeEntry?->team_id)->count(),
            $match->goals()->where('team_id', $match->awayEntry?->team_id)->count(),
        ];
    }

    public static function lastEntry(GameMatch $match): Goal|Card|null
    {
        $goal = $match->goals()->orderByDesc('entry_no')->first();
        $card = $match->cards()->orderByDesc('entry_no')->first();

        if ($goal === null || $card === null) {
            return $goal ?? $card;
        }

        return $goal->entry_no > $card->entry_no ? $goal : $card;
    }

    /** Checks the entry and puts a match that has not started on the pitch. */
    private function prepare(GameMatch $match, int $entryId, int $seen): TournamentTeam
    {
        $this->ensureOpen($match);
        $this->ensureCurrent($match, $seen);

        $entry = match ($entryId) {
            $match->home_entry_id => $match->homeEntry,
            $match->away_entry_id => $match->awayEntry,
            default => null,
        };

        if ($entry === null) {
            throw new MatchException('Ekipa mora biti iz ove utakmice.');
        }

        $this->ensureCanStart($match);

        if ($match->status === MatchStatus::Scheduled) {
            $match->update(['status' => MatchStatus::InProgress]);
        }

        return $entry;
    }

    private function ensureCurrent(GameMatch $match, int $seen): void
    {
        if ((self::lastEntry($match)->entry_no ?? 0) !== $seen) {
            throw new MatchException('Ekran nije bio svjež. Provjeri rezultat, pa nastavi.');
        }
    }

    private function ensureCanStart(GameMatch $match): void
    {
        $problem = $match->status === MatchStatus::Scheduled ? self::startProblem($match) : null;

        if ($problem !== null) {
            throw new MatchException($problem);
        }
    }

    private function ensureMayPlay(GameMatch $match, TournamentTeam $entry, int $playerId): void
    {
        $onRoster = TournamentPlayer::query()
            ->where('tournament_team_id', $entry->id)
            ->where('player_id', $playerId)
            ->exists();

        if (! $onRoster) {
            throw new MatchException('Igrač nije na spisku ove ekipe.');
        }

        $discipline = new Discipline($match);

        if ($discipline->isSentOff($playerId)) {
            throw new MatchException('Ovaj igrač ima crveni karton i više ne igra.');
        }

        if (isset($discipline->unavailable($entry)[$playerId])) {
            throw new MatchException('Ovaj igrač ne smije igrati ovu utakmicu.');
        }
    }
}
