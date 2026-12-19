<?php

namespace App\Filament\Resources\Seasons\Pages;

use App\Filament\Resources\Seasons\SeasonResource;
use App\Models\Season;
use Filament\Resources\Pages\CreateRecord;

class CreateSeason extends CreateRecord
{
    protected static string $resource = SeasonResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['rules'] = Season::normalizeRules($data['rules'] ?? []);

        return $data;
    }
}
