<?php

namespace App\Filament\Resources\Players\Tables;

use App\Models\Player;
use App\Models\TournamentPlayer;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlayersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->modifyQueryUsing(fn ($query) => $query->with('rosterEntries.registration.team'))
            ->columns([
                TextColumn::make('last_name')
                    ->label('Prezime')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('first_name')
                    ->label('Ime')
                    ->searchable()
                    ->sortable(),
                // Two players can have the same name; the teams tell them apart.
                TextColumn::make('teams')
                    ->label('Ekipe')
                    ->state(fn (Player $record): string => $record->rosterEntries
                        ->map(fn (TournamentPlayer $row): ?string => $row->registration?->team?->name)
                        ->filter()
                        ->unique()
                        ->join(', '))
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('birth_year')
                    ->label('Godište')
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('place')
                    ->label('Mjesto')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('roster_entries_count')
                    ->label('Turnira')
                    ->counts('rosterEntries')
                    ->sortable(),
                TextColumn::make('goals_count')
                    ->label('Golova')
                    ->counts('goals')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
