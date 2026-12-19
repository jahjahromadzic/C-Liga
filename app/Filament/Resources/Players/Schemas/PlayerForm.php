<?php

namespace App\Filament\Resources\Players\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class PlayerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Igrač')
                    ->description('Od igrača čuvamo samo ime, prezime, godište i mjesto.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('first_name')
                            ->label('Ime')
                            ->required()
                            ->maxLength(255)
                            ->dehydrateStateUsing(fn (string $state): string => Str::squish($state)),
                        TextInput::make('last_name')
                            ->label('Prezime')
                            ->required()
                            ->maxLength(255)
                            ->dehydrateStateUsing(fn (string $state): string => Str::squish($state)),
                        TextInput::make('birth_year')
                            ->label('Godište')
                            ->numeric()
                            ->minValue(1940)
                            ->maxValue(now()->year),
                        TextInput::make('place')
                            ->label('Mjesto')
                            ->maxLength(255),
                        Toggle::make('is_verified')
                            ->label('Provjeren')
                            ->default(true)
                            ->helperText('Igrači koje delegat doda na turniru su neprovjereni dok admin ne potvrdi da nisu duplikat.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
