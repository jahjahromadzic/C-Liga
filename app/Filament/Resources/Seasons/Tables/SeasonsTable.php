<?php

namespace App\Filament\Resources\Seasons\Tables;

use App\Enums\SeasonStatus;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SeasonsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                TextColumn::make('year')
                    ->label('Godina')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Naziv')
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('tournaments_count')
                    ->label('Turnira')
                    ->counts('tournaments')
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Izmijenjeno')
                    ->dateTime('d.m.Y. H:i')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(SeasonStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
