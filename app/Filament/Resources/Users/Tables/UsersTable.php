<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\UserRole;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Ime i prezime')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('phone')
                    ->label('Telefon')
                    ->placeholder('-'),
                TextColumn::make('role')
                    ->label('Uloga')
                    ->badge(),
                TextColumn::make('delegated_tournaments_count')
                    ->label('Turnira kao delegat')
                    ->counts('delegatedTournaments')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Aktivan')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Uloga')
                    ->options(UserRole::class),
                TernaryFilter::make('is_active')
                    ->label('Aktivan'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
