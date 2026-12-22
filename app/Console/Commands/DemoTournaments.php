<?php

namespace App\Console\Commands;

use App\Enums\SeasonStatus;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Enums\UserRole;
use App\League\Roster;
use App\League\TeamRegistration;
use App\Models\Charge;
use App\Models\Player;
use App\Models\PointAdjustment;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * A demo delegate with two tournaments ready for the draw, for trying out the delegate panel.
 * Running it again starts from the beginning. Works only on a developer's computer.
 */
#[Signature('demo:tournaments {--delete : Only delete the demo data}')]
#[Description('Create (or delete) a demo delegate with two tournaments ready for the draw')]
class DemoTournaments extends Command
{
    private const string EMAIL = 'demo.delegat@cliga.test';

    private const string PASSWORD = 'demo-delegat-2027';

    private const array TEAMS = [
        'Una Bihać', 'Krupa United', 'Stari Grad Ostrožac', 'Šturlić City', 'Pećigrad Futsal',
        'Auto Centar Bajram', 'Kafe Bar Korzo', 'Mala Kladuša 09', 'Ćoralići Team', 'Skokovi Junior',
    ];

    private const array LAST_NAMES = [
        'Alić', 'Bajrić', 'Begić', 'Ćehić', 'Delić', 'Dizdarević', 'Džaferović', 'Đulić', 'Hadžić', 'Halilović',
        'Hodžić', 'Husić', 'Ibrahimović', 'Jusić', 'Karić', 'Kovačević', 'Ljubijankić', 'Mašić', 'Mehić', 'Muratović',
        'Nadarević', 'Okanović', 'Omerović', 'Pajazetović', 'Ramić', 'Sefić', 'Selimović', 'Šabić', 'Tahirović', 'Zulić',
    ];

    private const array FIRST_NAMES = [
        'Adnan', 'Amar', 'Armin', 'Benjamin', 'Damir', 'Denis', 'Edin', 'Emir', 'Haris', 'Jasmin', 'Kenan', 'Mirza', 'Nermin',
    ];

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Demo podaci se prave samo na lokalnom računaru.');

            return self::FAILURE;
        }

        DB::transaction(function (): void {
            $this->deleteDemo();

            if (! $this->option('delete')) {
                $this->createDemo();
            }
        });

        if ($this->option('delete')) {
            $this->info('Demo podaci su obrisani.');

            return self::SUCCESS;
        }

        $this->info('Demo podaci su spremni.');
        $this->line('Prijava: '.route('login'));
        $this->line('E-mail:  '.self::EMAIL);
        $this->line('Šifra:   '.self::PASSWORD);

        return self::SUCCESS;
    }

    private function createDemo(): void
    {
        $delegate = User::create([
            'name' => 'Demo Delegat',
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
            'role' => UserRole::Delegate,
            'is_active' => true,
        ]);
        $delegate->forceFill(['email_verified_at' => now()])->save();

        $season = Season::query()->where('status', SeasonStatus::Active)->latest('year')->first()
            ?? Season::query()->latest('year')->first()
            ?? Season::create(['year' => 2027, 'name' => 'C-Liga 2027', 'status' => SeasonStatus::Active]);

        $cup = $this->tournament($season, $delegate, 'Demo Kup Ostrožac', 'Ostrožac', '06-11', '06-13');
        $this->registerTeams($cup, $delegate, self::TEAMS);

        $groups = $this->tournament($season, $delegate, 'Demo Turnir Pećigrad', 'Pećigrad', '06-18', '06-20');
        $this->registerTeams($groups, $delegate, array_slice(self::TEAMS, 0, 8), copyPlayers: true);
    }

    private function tournament(Season $season, User $delegate, string $name, string $location, string $from, string $to): Tournament
    {
        return Tournament::create([
            'season_id' => $season->id,
            'delegate_id' => $delegate->id,
            'ordinal' => (int) $season->tournaments()->max('ordinal') + 1,
            'type' => TournamentType::Regular,
            'name' => $name,
            'location' => $location,
            'starts_on' => "{$season->year}-{$from}",
            'ends_on' => "{$season->year}-{$to}",
            'organizer_name' => 'Demo Organizator',
            'organizer_phone' => '061 000 000',
            'status' => TournamentStatus::Planned,
        ]);
    }

    /**
     * The first team has 11 players (one pays the fee). At the cup the last team has only 2, too
     * few to play; at the second tournament the last team has none, to try "Preuzmi spisak".
     *
     * @param  list<string>  $names
     */
    private function registerTeams(Tournament $tournament, User $delegate, array $names, bool $copyPlayers = false): void
    {
        $registration = new TeamRegistration($tournament, $delegate);
        $last = count($names) - 1;
        $person = 0;

        foreach ($names as $index => $name) {
            $roster = new Roster($registration->register($name), $delegate);

            if ($copyPlayers) {
                if ($index !== $last) {
                    $roster->copyFromLastTournament();
                }

                continue;
            }

            $size = match ($index) {
                0 => 11,
                $last => 2,
                default => 8,
            };

            for ($number = 1; $number <= $size; $number++) {
                // 30 last names and 13 first names have no common factor, so no full name repeats.
                $roster->addNew(
                    self::FIRST_NAMES[$person % count(self::FIRST_NAMES)],
                    self::LAST_NAMES[$person % count(self::LAST_NAMES)],
                    $number,
                );
                $person++;
            }
        }
    }

    /** The demo tournaments (never another one he was given), and the teams and players he added. */
    private function deleteDemo(): void
    {
        $delegate = User::query()->where('email', self::EMAIL)->first();

        if ($delegate === null) {
            return;
        }

        foreach (Tournament::query()->where('delegate_id', $delegate->id)->whereLike('name', 'Demo %')->get() as $tournament) {
            Charge::query()->where('tournament_id', $tournament->id)->delete();
            PointAdjustment::query()->where('tournament_id', $tournament->id)->delete();
            $tournament->matches()->reorder()->delete(); // with goals and cards
            $tournament->delete();                       // with teams, lists of players and groups
        }

        Player::query()
            ->where('created_by', $delegate->id)
            ->whereDoesntHave('rosterEntries')
            ->whereDoesntHave('charges')
            ->delete();

        Team::query()
            ->where('created_by', $delegate->id)
            ->whereNotIn('id', TournamentTeam::query()->select('team_id'))
            ->whereNotIn('id', Charge::query()->whereNotNull('team_id')->select('team_id'))
            ->delete();

        $delegate->delete();
    }
}
