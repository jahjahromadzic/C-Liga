<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What guests see for a match (docs/LEAGUE_RULES.md, section 8). Based on the order, never the clock.
 */
enum MatchPublicStatus: string implements HasLabel
{
    case Finished = 'finished';
    case OnPitch = 'on_pitch';
    case Next = 'next';
    case Upcoming = 'upcoming';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Finished => 'Završeno',
            self::OnPitch => 'Na terenu',
            self::Next => 'Slijedi',
            self::Upcoming => 'Na rasporedu',
            self::Cancelled => 'Otkazano',
        };
    }
}
