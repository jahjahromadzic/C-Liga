<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MatchStatus: string implements HasLabel
{
    case Scheduled = 'scheduled';

    /** Started by the delegate; guests see "Na terenu" without a score. */
    case InProgress = 'in_progress';

    case Finished = 'finished';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Zakazana',
            self::InProgress => 'U toku',
            self::Finished => 'Završena',
            self::Cancelled => 'Otkazana',
        };
    }
}
