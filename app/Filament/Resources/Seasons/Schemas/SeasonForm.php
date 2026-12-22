<?php

namespace App\Filament\Resources\Seasons\Schemas;

use App\Enums\SeasonStatus;
use App\Models\Season;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SeasonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Sezona')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('year')
                            ->label('Godina')
                            ->numeric()
                            ->required()
                            ->minValue(2009)
                            ->maxValue(2100)
                            ->unique(ignoreRecord: true)
                            ->default(now()->year + 1),
                        TextInput::make('name')
                            ->label('Naziv')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('C-Liga 2027'),
                        Select::make('status')
                            ->label('Status')
                            ->options(SeasonStatus::class)
                            ->required()
                            ->default(SeasonStatus::Draft),
                    ]),

                Section::make('Bodovanje')
                    ->description('Bodovi koje ekipe dobijaju na turnirima (Propozicije, čl. 2.6, 3.6, 9.6, 17.6, 20.6).')
                    ->columns(3)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        self::rule('participation_points', 'Bodovi za učešće', 'bod'),
                        self::rule('first_advance_points', 'Bodovi za prvi prolaz', 'bod', 'Svaki sljedeći krug nosi duplo: 2, 4, 8, 16, 32, 64.'),
                        self::rule('third_place_bonus_ratio', 'Bonus za 3. mjesto', null, '0,5 = pola bodova sljedećeg kruga.')->step(0.05),
                        self::rule('full_attendance_bonus', 'Bonus za sve turnire', 'bod'),
                        self::rule('no_show_points', 'Bodovi za nedolazak', 'bod', 'Negativan broj, npr. -1.'),
                    ]),

                Section::make('Igrači i disciplina')
                    ->description('Čl. 7.11, 10.11 i 11.16.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        self::rule('max_players_per_tournament', 'Najviše igrača na turniru', 'igrača'),
                        self::rule('min_players_to_start', 'Najmanje igrača za početak', 'igrača', 'Bez toga utakmica ne može početi (2 igrača i golman).'),
                        self::rule('free_players_limit', 'Besplatno igrača', 'igrača', 'Svaki igrač preko ovog broja plaća taksu.'),
                        self::rule('yellow_cards_for_suspension', 'Žutih kartona za pauzu', 'kartona', 'Na jednom turniru.'),
                    ]),

                Section::make('Takse i kazne')
                    ->description('Iznosi u KM (čl. 2.3, 2.4, 5.3, 10.11, 20.6).')
                    ->columns(3)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        self::rule('team_membership_fee', 'Članarina ekipe', 'KM'),
                        self::rule('extra_player_fee', 'Igrač preko limita', 'KM'),
                        self::rule('red_card_fine', 'Crveni karton', 'KM'),
                        self::rule('no_show_fine', 'Nedolazak ekipe', 'KM'),
                        self::rule('name_change_fee', 'Promjena naziva ekipe', 'KM'),
                    ]),

                Section::make('Finale')
                    ->description('Čl. 2.7, 2.9, 3.9, 7.6 i 7.9.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        self::rule('finals_team_count', 'Ekipa na Finalu', 'ekipa'),
                        self::rule('finals_min_attendance_pct', 'Potrebno učešće za Finale', '%'),
                        self::rule('finals_max_players', 'Najviše igrača na Finalu', 'igrača'),
                        self::rule('finals_new_players', 'Najviše novih igrača', 'igrača'),
                        self::rule('finals_new_player_fee', 'Taksa za novog igrača', 'KM'),
                        self::rule('finals_no_show_fine', 'Kazna za izostanak s Finala', 'KM'),
                        self::rule('finals_no_show_points', 'Bodovi za izostanak s Finala', 'bod', 'Oduzimaju se u sljedećoj sezoni.'),
                    ]),
            ]);
    }

    /** One season rule, stored in the `rules` jsonb column. */
    private static function rule(string $key, string $label, ?string $suffix = null, ?string $help = null): TextInput
    {
        return TextInput::make("rules.{$key}")
            ->label($label)
            ->numeric()
            ->required()
            ->default(Season::DEFAULT_RULES[$key])
            ->suffix($suffix)
            ->helperText($help);
    }
}
