<?php

namespace App\Filament\Resources\Players\Pages;

use App\Filament\Resources\Players\PlayerResource;
use App\Models\Player;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPlayer extends EditRecord
{
    protected static string $resource = PlayerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // A player who was on any roster keeps their history: they cannot be deleted.
            DeleteAction::make()
                ->visible(fn (Player $record): bool => ! $record->rosterEntries()->exists()
                    && ! $record->goals()->exists()),
        ];
    }
}
