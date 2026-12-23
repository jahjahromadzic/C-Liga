<?php

namespace App\League;

use App\Models\Team;
use Illuminate\Support\Str;

/**
 * A team plays under its own name, sometimes with a sponsor added for one tournament:
 * "Boss Star", "Boss Star & Autoservis ASKO". The points always go to the first part of the
 * name (čl. 3.4, 5.4), so both must end up as one team — docs/LEAGUE_RULES.md, section 12.
 */
final readonly class TeamName
{
    private const int MAX_SIMILAR = 5;

    /** Kind of club, often left out or written differently: "MNK Brekovica", "Brekovica". */
    private const array CLUB = ['mnk', 'nk', 'fc', 'kmf', 'mz', 'src', 'sc'];

    public string $full;

    public function __construct(string $name)
    {
        $this->full = Str::squish($name);
    }

    /** Without the sponsor: "Boss Star & Autoservis ASKO" → "Boss Star". */
    public function base(): string
    {
        $base = Str::squish(explode('&', $this->full, 2)[0]);

        return $base === '' ? $this->full : $base;
    }

    public function known(): ?Team
    {
        return Team::query()->whereRaw('lower(name) = lower(?)', [$this->full])->first();
    }

    /**
     * Teams that may be this one: the same first part, one name inside the other, or a typing error.
     *
     * @return list<Team>
     */
    public function similar(): array
    {
        $similar = [];

        foreach (Team::query()->orderBy('name')->get() as $team) {
            if ($this->looksLike(new self($team->name))) {
                $similar[] = $team;
            }
        }

        return array_slice($similar, 0, self::MAX_SIMILAR);
    }

    /** The sponsor typed together with the name of this team; null when it is just its own name. */
    public function sponsorFor(Team $team): ?string
    {
        return self::words($this->full) === self::words($team->name)
            ? null
            : self::sponsor(explode('&', $this->full, 2)[1] ?? null);
    }

    /** "Boss Star" with "Autoservis ASKO" → "Boss Star & Autoservis ASKO" */
    public function with(?string $sponsor): string
    {
        return $sponsor === null ? $this->full : "{$this->base()} & {$sponsor}";
    }

    /** A sponsor as the delegate typed it, maybe with "&" in front; null when empty. */
    public static function sponsor(?string $typed): ?string
    {
        $sponsor = Str::squish(ltrim((string) $typed, " &\t\n"));

        return $sponsor === '' ? null : $sponsor;
    }

    private function looksLike(self $other): bool
    {
        $mine = self::words($this->full);
        $theirs = self::words($other->full);

        if ($mine === [] || $theirs === []) {
            return false;
        }

        $shorter = min(count($mine), count($theirs));

        return self::words($this->base()) === self::words($other->base())
            || array_slice($mine, 0, $shorter) === array_slice($theirs, 0, $shorter)
            || self::typingError($mine, $theirs)
            || self::typingError(self::words($this->base()), self::words($other->base()));
    }

    /**
     * @param  list<string>  $first
     * @param  list<string>  $second
     */
    private static function typingError(array $first, array $second): bool
    {
        $a = implode('', $first);
        $b = implode('', $second);
        $length = min(strlen($a), strlen($b));

        return $length >= 4 && levenshtein($a, $b) <= ($length >= 8 ? 2 : 1);
    }

    /** @return list<string> without letter case, č/ć/š/ž/đ, punctuation and the kind of club */
    private static function words(string $name): array
    {
        $plain = Str::lower(Str::ascii(str_replace(['đ', 'Đ'], 'd', $name)));
        $words = array_values(array_filter(explode(' ', (string) preg_replace('/[^a-z0-9]+/', ' ', $plain)), fn (string $word): bool => $word !== ''));

        return count($words) > 1 && in_array($words[0], self::CLUB, true) ? array_slice($words, 1) : $words;
    }
}
