<?php

namespace App\Console\Commands;

use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\SeasonStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Enums\UserRole;
use App\League\GroupDraw;
use App\League\KnockoutDraw;
use App\League\MatchResult;
use App\League\MatchSheet;
use App\League\Roster;
use App\League\TeamRegistration;
use App\League\TournamentApproval;
use App\League\TournamentSubmission;
use App\Models\Charge;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\PointAdjustment;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentPlayer;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for trying out the delegate panel and the public pages: a demo delegate with two
 * tournaments ready for the draw, two being played (cup and groups) and two approved ones, which
 * fill the league table and the scorers. Results are random, but entered as a delegate would.
 * Running it again starts from the beginning. Works only on a developer's computer.
 */
#[Signature('demo:tournaments {--delete : Only delete the demo data}')]
#[Description('Create (or delete) a demo delegate with tournaments in every state')]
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

        $season = Tournament::query()->whereLike('name', 'Demo %')->latest('id')->first()?->season;

        $this->info('Demo podaci su spremni.');
        $this->line("Sezona:  {$season?->year}. ({$season?->status->getLabel()})");
        $this->line('Za goste: '.route('home'));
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

        foreach ([['Demo Kup Cazin', 'Cazin', '05-14', '05-16'], ['Demo Kup Tržac', 'Tržac', '05-21', '05-23']] as [$name, $location, $from, $to]) {
            $this->playToTheEnd($this->readyTournament($season, $delegate, $name, $location, $from, $to), $delegate);
        }

        // Being played: the second round of a cup, and the middle of a group stage.
        $live = $this->readyTournament($season, $delegate, 'Demo Kup Gata', 'Gata', '05-28', '05-30');
        (new KnockoutDraw($live))->drawRandom();
        $this->play($live, $delegate);
        (new KnockoutDraw($live))->drawRandom();
        $this->startNext($live, $delegate);

        $liveGroups = $this->readyTournament($season, $delegate, 'Demo Turnir Konjodor', 'Konjodor', '05-28', '05-30');
        $liveGroups->update(['format' => TournamentFormat::GroupsKnockout]);
        (new GroupDraw($liveGroups))->drawRandom(2, 2);
        $this->play($liveGroups, $delegate, 5);
        $this->startNext($liveGroups, $delegate);
    }

    /** Eight teams, all with the players from the demo cup. */
    private function readyTournament(Season $season, User $delegate, string $name, string $location, string $from, string $to): Tournament
    {
        $tournament = $this->tournament($season, $delegate, $name, $location, $from, $to);
        $tournament->update(['prize_fund' => 5000, 'first_prize' => 2000, 'entry_fee' => 200]);
        $registration = new TeamRegistration($tournament, $delegate);

        foreach (array_slice(self::TEAMS, 0, 8) as $team) {
            (new Roster($registration->register($team), $delegate))->copyFromLastTournament();
        }

        return $tournament;
    }

    /** All rounds, the awards, handing over and the approval. */
    private function playToTheEnd(Tournament $tournament, User $delegate): void
    {
        while (! $tournament->matches()->where('stage', MatchStage::Final)->exists()) {
            $draw = new KnockoutDraw($tournament);
            $draw->drawRandom($draw->canAddThirdPlaceMatch($draw->next()));
            $this->play($tournament, $delegate);
        }

        $tournament->refresh();
        $submission = new TournamentSubmission($tournament);
        $players = $tournament->rosterEntries()->inRandomOrder()->limit(2)->pluck('player_id');

        $submission->choose('top_scorer', $submission->leadingScorers()['playerIds'][0] ?? null);
        $submission->choose('best_player', $players->first());
        $submission->choose('best_goalkeeper', $players->last());
        $submission->choose('fair_play', $tournament->registrations()->inRandomOrder()->value('team_id'));
        $submission->setCharity(100);

        foreach (['organizer_president', 'leader', 'referees', 'timekeeper'] as $detail) {
            $submission->setDetail($detail, 'Demo Osoba');
        }

        $submission->submit();

        (new TournamentApproval)->approve($tournament->refresh(), $delegate);
    }

    /** Plays the waiting matches in order, all of them or the given number. */
    private function play(Tournament $tournament, User $delegate, ?int $limit = null): void
    {
        $matches = $this->waiting($tournament);

        foreach (array_slice($matches, 0, $limit) as $match) {
            $goals = $this->score($match, $delegate, random_int(0, 5), random_int(0, 5));
            [$home, $away] = MatchSheet::score($match);
            $draw = $home === $away;

            (new MatchSheet($match, $delegate))->finish($draw ? 3 : null, $draw ? 2 : null, $goals);
            (new MatchResult)->setFouls($match, random_int(0, 5), random_int(0, 5));
        }
    }

    /** Puts the next match on the pitch, with goals that guests must not see yet. */
    private function startNext(Tournament $tournament, User $delegate): void
    {
        $match = $this->waiting($tournament)[0];
        (new MatchSheet($match, $delegate))->start();
        $this->score($match, $delegate, 2, 1);
    }

    /** @return list<GameMatch> */
    private function waiting(Tournament $tournament): array
    {
        return array_values($tournament->matches()->where('status', MatchStatus::Scheduled)->get()->all());
    }

    /** Enters the goals; most of them go to the first players on the list. Returns the number of goals. */
    private function score(GameMatch $match, User $delegate, int $home, int $away): int
    {
        $sheet = new MatchSheet($match, $delegate);
        $entered = 0;

        foreach ([[$match->homeEntry, $home], [$match->awayEntry, $away]] as [$entry, $goals]) {
            if ($entry === null) {
                continue;
            }

            $players = $entry->roster()->orderBy('id')->get()
                ->map(fn (TournamentPlayer $row): int => $row->player_id)
                ->values();

            for ($i = 0; $i < $goals; $i++) {
                $index = min(random_int(0, 7), random_int(0, 7));
                $sheet->addGoal($entry->id, $players->get($index), false, $entered++);
            }
        }

        return $entered;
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
