<?php

namespace App\Filament\Resources\Players\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class PlayersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')
                    ->label('Prezime')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('first_name')
                    ->label('Ime')
                    ->searchable()
                    ->sortable(),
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
                IconColumn::make('is_verified')
                    ->label('Provjeren')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_verified')
                    ->label('Provjeren'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
