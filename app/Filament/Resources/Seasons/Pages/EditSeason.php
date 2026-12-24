<?php

namespace App\Filament\Resources\Seasons\Pages;

use App\Filament\Resources\Seasons\SeasonResource;
use App\League\FinalsDraw;
use App\Models\Season;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditSeason extends EditRecord
{
    protected static string $resource = SeasonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->tieAction(),
            // A season with tournaments cannot be deleted: its results would be lost.
            DeleteAction::make()
                ->visible(fn (Season $record): bool => ! $record->tournaments()->exists()),
        ];
    }

    /** Shown only when teams that fight for the Finale are equal on every rule of čl. 5.6. */
    private function tieAction(): Action
    {
        return Action::make('tie')
            ->label('Riješi izjednačene ekipe')
            ->color('warning')
            ->visible(fn (Season $record): bool => $this->tiedTeams($record) !== [])
            ->modalHeading('Izjednačene ekipe')
            ->modalDescription('Ove ekipe su jednake po svim pravilima iz člana 5.6. Upišite koja je bolja poslije utakmice na neutralnom terenu ili po odluci Radne grupe.')
            ->schema(fn (Season $record): array => [
                Select::make('team_id')
                    ->label('Bolja ekipa')
                    ->options($this->tiedTeams($record))
                    ->required(),
            ])
            ->modalSubmitActionLabel('Sačuvaj')
            ->action(function (Season $record, array $data): void {
                $record->update(['tie_order' => [...$record->tie_order ?? [], (int) $data['team_id']]]);

                Notification::make()->title('Poredak je sačuvan.')->success()->send();
            });
    }

    /** @return array<int, string> team id → name; empty while tournaments are still played */
    private function tiedTeams(Season $season): array
    {
        $names = [];

        foreach (FinalsDraw::undecided($season) as $team) {
            $names[$team->id] = $team->name;
        }

        return $names;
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
