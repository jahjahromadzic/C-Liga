<?php

namespace App\Filament\Resources\Tournaments\Schemas;

use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Enums\UserRole;
use App\Models\Season;
use App\Models\Tournament;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

/**
 * An approved tournament is in the league table, so everything that affects points is locked
 * until the admin reopens it. Money, organizer and notes can always be corrected.
 */
class TournamentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Osnovno')
                    ->disabled(self::isLocked(...))
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('season_id')
                            ->label('Sezona')
                            ->relationship('season', 'name')
                            ->required()
                            ->default(fn (): ?int => Season::query()->orderByDesc('year')->value('id')),
                        TextInput::make('ordinal')
                            ->label('Redni broj u sezoni')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue(99)
                            // One number per season: "15. turnir" exists only once in 2027.
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('season_id', $get('season_id')),
                            ),
                        TextInput::make('name')
                            ->label('Naziv turnira')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Bugar 92 & Gata 2027'),
                        Select::make('type')
                            ->label('Vrsta')
                            ->options(TournamentType::class)
                            ->required()
                            ->default(TournamentType::Regular),
                        Select::make('format')
                            ->label('Sistem takmičenja')
                            ->options(TournamentFormat::class)
                            // The delegate chooses it with the first draw, on the tournament day.
                            ->disabled()
                            ->visible(fn (?Tournament $record): bool => $record?->matches()->exists() ?? false),
                    ]),

                Section::make('Termin i mjesto')
                    ->disabled(self::isLocked(...))
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('location')
                            ->label('Mjesto')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Gata'),
                        DatePicker::make('starts_on')
                            ->label('Početak')
                            ->required()
                            ->native(false)
                            ->displayFormat('d.m.Y.'),
                        DatePicker::make('ends_on')
                            ->label('Završetak')
                            ->required()
                            ->native(false)
                            ->displayFormat('d.m.Y.')
                            ->afterOrEqual('starts_on'),
                    ]),

                Section::make('Organizator')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        TextInput::make('organizer_name')
                            ->label('Organizator')
                            ->maxLength(255)
                            ->placeholder('Udruženje, MZ ili inicijativa'),
                        TextInput::make('organizer_phone')
                            ->label('Telefon organizatora')
                            ->tel()
                            ->maxLength(30),
                    ]),

                Section::make('Novac')
                    ->description('Iznosi u KM. Popunite prije turnira, ako je poznato.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        self::money('entry_fee', 'Kotizacija'),
                        self::money('reentry_fee', 'Dokup (dodatna prijava)'),
                        self::money('prize_fund', 'Nagradni fond'),
                        self::money('first_prize', 'Prva nagrada'),
                        // Known only after the tournament: the delegate enters it when submitting.
                        self::money('charity_amount', 'C-Duga (prikupljeno)')
                            ->helperText('Upisuje se poslije turnira.')
                            ->visibleOn('edit'),
                    ]),

                Section::make('Delegat i status')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('delegate_id')
                            ->label('Delegat')
                            ->disabled(self::isLocked(...))
                            ->relationship(
                                name: 'delegate',
                                titleAttribute: 'name',
                                modifyQueryUsing: self::activeDelegates(...),
                            )
                            ->searchable()
                            ->preload()
                            ->helperText('Samo aktivni korisnici s ulogom delegata.'),
                        Select::make('status')
                            ->label('Status')
                            ->disabled(self::isLocked(...))
                            ->options(TournamentStatus::class)
                            // "Odobren" is set only by the Odobri button, which also stores the points.
                            ->disableOptionWhen(fn (string $value): bool => $value === TournamentStatus::Approved->value)
                            ->required()
                            ->default(TournamentStatus::Planned)
                            ->helperText('Turnir se odobrava dugmetom "Odobri" kad je predan.'),
                        Textarea::make('notes')
                            ->label('Napomena')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    private static function isLocked(?Tournament $record): bool
    {
        return $record?->isApproved() ?? false;
    }

    private static function money(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->step(0.01)
            ->suffix('KM');
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private static function activeDelegates(Builder $query): Builder
    {
        return $query
            ->where('role', UserRole::Delegate)
            ->where('is_active', true)
            ->orderBy('name');
    }
}
