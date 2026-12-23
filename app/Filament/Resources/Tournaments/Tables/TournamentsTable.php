<?php

namespace App\Filament\Resources\Tournaments\Tables;

use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Models\Tournament;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TournamentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('season.year')
                    ->label('Sezona')
                    ->sortable(),
                TextColumn::make('ordinal')
                    ->label('Br.')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Naziv')
                    ->searchable()
                    ->description(fn (Tournament $record): string => $record->location),
                TextColumn::make('starts_on')
                    ->label('Termin')
                    ->date('d.m.Y.')
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Vrsta')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('delegate.name')
                    ->label('Delegat')
                    ->placeholder('nije dodijeljen'),
                TextColumn::make('registrations_count')
                    ->label('Ekipa')
                    // A re-entry is not another team.
                    ->counts(['registrations' => fn ($query) => $query->where('is_reentry', false)])
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('prize_fund')
                    ->label('Nagradni fond')
                    ->numeric(decimalPlaces: 0, decimalSeparator: ',', thousandsSeparator: '.')
                    ->suffix(' KM')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('season')
                    ->label('Sezona')
                    ->relationship('season', 'name'),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(TournamentStatus::class),
                SelectFilter::make('type')
                    ->label('Vrsta')
                    ->options(TournamentType::class),
            ])
            ->recordActions([
                Action::make('card')
                    ->label('Karton')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->visible(fn (Tournament $record): bool => $record->isHandedOver())
                    ->url(fn (Tournament $record): string => route('delegate.submission.card', $record), shouldOpenInNewTab: true),
                EditAction::make(),
            ]);
    }
}
