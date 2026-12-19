<?php

namespace App\Filament\Resources\Seasons\Pages;

use App\Filament\Resources\Seasons\SeasonResource;
use App\Models\Season;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSeason extends EditRecord
{
    protected static string $resource = SeasonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // A season with tournaments cannot be deleted: its results would be lost.
            DeleteAction::make()
                ->visible(fn (Season $record): bool => ! $record->tournaments()->exists()),
        ];
    }

    /** Rules added after this season was saved show their default value. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['rules'] = Season::normalizeRules($data['rules'] ?? []);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['rules'] = Season::normalizeRules($data['rules'] ?? []);

        return $data;
    }
}
