<?php

namespace App\Filament\Resources\Tournaments\Schemas;

use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Enums\UserRole;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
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
                            ->default(fn (): int => 1 + (int) Tournament::query()
                                ->where('season_id', Season::query()->orderByDesc('year')->value('id'))
                                ->max('ordinal'))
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
                        Select::make('match_minutes')
                            ->label('Trajanje utakmice')
                            ->options(Tournament::MATCH_MINUTES)
                            ->required()
                            ->default(20)
                            ->helperText('Određuje organizator (čl. 5.15).'),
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
                        self::text('organizer_president', 'Predsjednik organizacionog odbora'),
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

                Section::make('Najbolji pojedinci')
                    ->description('Upisuje ih delegat na kraju turnira. Ovdje se mogu ispraviti.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsible()
                    ->visible(fn (?Tournament $record): bool => $record?->matches()->exists() ?? false)
                    ->schema([
                        self::player('top_scorer_id', 'Najbolji strijelac'),
                        self::player('best_player_id', 'Najbolji igrač'),
                        self::player('best_goalkeeper_id', 'Najbolji vratar'),
                        Select::make('fair_play_team_id')
                            ->label('Fair play ekipa')
                            ->searchable()
                            ->options(fn (?Tournament $record): array => $record === null ? [] : Team::query()
                                ->whereIn('id', $record->registrations()->select('team_id'))
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all()),
                    ]),

                Section::make('Službena lica i sadržaj')
                    ->description('Upisuje ih delegat na kraju turnira, za karton turnira. Ovdje se mogu ispraviti.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsible()
                    ->visible(fn (?Tournament $record): bool => $record?->matches()->exists() ?? false)
                    ->schema([
                        self::text('referees', 'Suci'),
                        self::text('leader', 'Voditelj turnira'),
                        self::text('timekeeper', 'Osoba na semaforu'),
                        self::text('medical_staff', 'Sanitet'),
                        self::text('extras', 'Dodatni sadržaj')->columnSpanFull(),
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
                            // "Predan" is set when the delegate sends it, which checks that nothing is missing.
                            // The status a tournament already has stays allowed, or nothing else could be saved either.
                            ->disableOptionWhen(fn (string $value, ?Tournament $record): bool => in_array($value, [TournamentStatus::Approved->value, TournamentStatus::Submitted->value], true)
                                && $record?->status->value !== $value)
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

    /** One of the players who were at the tournament. */
    private static function player(string $name, string $label): Select
    {
        return Select::make($name)
            ->label($label)
            ->searchable()
            ->options(fn (?Tournament $record): array => $record === null ? [] : $record->rosterEntries()
                ->with(['player', 'registration.team'])
                ->get()
                ->mapWithKeys(fn (TournamentPlayer $row): array => [
                    $row->player_id => "{$row->player?->last_name} {$row->player?->first_name} ({$row->registration?->nameHere()})",
                ])
                ->sort()
                ->all());
    }

    private static function text(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)->maxLength(255);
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
