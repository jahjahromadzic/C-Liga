<?php

namespace App\Filament\Resources\Tournaments\Pages;

use App\Filament\Resources\Tournaments\TournamentResource;
use App\Models\Tournament;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTournament extends EditRecord
{
    protected static string $resource = TournamentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Only an empty tournament can be deleted: registrations and matches would be lost.
            DeleteAction::make()
                ->visible(fn (Tournament $record): bool => ! $record->registrations()->exists()
                    && ! $record->matches()->exists()),
        ];
    }
}
