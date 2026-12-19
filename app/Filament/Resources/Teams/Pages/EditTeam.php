<?php

namespace App\Filament\Resources\Teams\Pages;

use App\Filament\Resources\Teams\TeamResource;
use App\Models\Team;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTeam extends EditRecord
{
    protected static string $resource = TeamResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // A team that played anywhere keeps its history: it cannot be deleted.
            DeleteAction::make()
                ->visible(fn (Team $record): bool => ! $record->registrations()->exists()),
        ];
    }
}
