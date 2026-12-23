<?php

namespace App\Filament\Resources\Teams\Schemas;

use App\Models\Team;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class TeamForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ekipa')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label('Naziv ekipe')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Boss Star')
                            ->helperText('Osnovni naziv, bez sponzora. Ovdje se ispravljaju samo greške u pisanju: ekipa s novim imenom je nova ekipa, bez starih bodova (čl. 1.4).')
                            ->dehydrateStateUsing(fn (string $state): string => Str::squish($state))
                            ->rule(fn (?Team $record): Closure => self::uniqueNameRule($record)),
                        TextInput::make('place')
                            ->label('Mjesto')
                            ->maxLength(255),
                    ]),

                Section::make('Predstavnik ekipe')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('representative_name')
                            ->label('Ime i prezime')
                            ->maxLength(255),
                        TextInput::make('representative_phone')
                            ->label('Telefon')
                            ->tel()
                            ->maxLength(30),
                    ]),

                Section::make('Napomena')
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('notes')
                            ->hiddenLabel()
                            ->rows(3),
                    ]),
            ]);
    }

    /**
     * Team names are unique regardless of letter case and extra spaces
     * ("Boss Star" = "boss  star"). The database enforces the same with a lower(name) index.
     */
    private static function uniqueNameRule(?Team $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $name = Str::lower(Str::squish((string) $value));

            $query = Team::query()->whereRaw('lower(name) = ?', [$name]);

            if ($record !== null) {
                $query->whereKeyNot($record->getKey());
            }

            $exists = $query->exists();

            if ($exists) {
                $fail('Ekipa s ovim nazivom već postoji.');
            }
        };
    }
}
