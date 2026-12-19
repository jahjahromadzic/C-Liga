<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Korisnik')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label('Ime i prezime')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            // Stored in lowercase so the login works however it is typed.
                            ->dehydrateStateUsing(fn (string $state): string => Str::lower($state)),
                        TextInput::make('phone')
                            ->label('Telefon')
                            ->tel()
                            ->maxLength(30),
                        TextInput::make('password')
                            ->label('Lozinka')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->maxLength(255)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            // Empty on edit = keep the current password. The model hashes it.
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): ?string => $operation === 'edit'
                                ? 'Ostavite prazno da lozinka ostane ista.'
                                : null),
                    ]),

                Section::make('Pristup')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('role')
                            ->label('Uloga')
                            ->options(UserRole::class)
                            ->required()
                            ->default(UserRole::Delegate)
                            ->helperText('Administrator radi u /admin, delegat unosi utakmice svojih turnira.')
                            ->disabled(fn (?User $record): bool => self::isCurrentUser($record)),
                        Toggle::make('is_active')
                            ->label('Aktivan')
                            ->default(true)
                            ->helperText('Neaktivan korisnik se ne može prijaviti.')
                            ->disabled(fn (?User $record): bool => self::isCurrentUser($record)),
                    ]),
            ]);
    }

    /** An admin cannot change their own role or deactivate themselves (and lock themselves out). */
    private static function isCurrentUser(?User $record): bool
    {
        return $record !== null && $record->getKey() === auth()->id();
    }
}
