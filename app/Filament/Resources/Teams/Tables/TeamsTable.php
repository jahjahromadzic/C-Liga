<?php

namespace App\Filament\Resources\Teams\Tables;

use App\Models\Team;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class TeamsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Naziv')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('place')
                    ->label('Mjesto')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('representative_name')
                    ->label('Predstavnik')
                    ->placeholder('-')
                    ->description(fn (Team $record): ?string => $record->representative_phone),
                TextColumn::make('registrations_count')
                    ->label('Turnira')
                    ->counts('registrations')
                    ->sortable(),
                IconColumn::make('is_verified')
                    ->label('Provjerena')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_verified')
                    ->label('Provjerena'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
