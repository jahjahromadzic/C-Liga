<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SeasonStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Active = 'active';
    case Finished = 'finished';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'U pripremi',
            self::Active => 'Aktivna',
            self::Finished => 'Završena',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Active => 'success',
            self::Finished => 'info',
        };
    }
}
