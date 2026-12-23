<?php

namespace App\League;

use App\Enums\RegistrationStatus;
use App\Enums\TournamentStatus;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Teams of a tournament, entered before the draw — docs/LEAGUE_RULES.md, section 12.
 *
 * The list of teams changes only until the draw. A sponsor may be added later too (čl. 5.4).
 * The teams of the Finale come from the league table (FinalsDraw), so they are not entered here.
 */
final class TeamRegistration
{
    public function __construct(
        private readonly Tournament $tournament,
        private readonly User $user,
    ) {}

    /**
     * @param  Team|null  $team  the delegate says it is this team, maybe with another sponsor
     * @param  bool  $another  he says it is none of the similar ones
     */
    public function register(string $name, ?Team $team = null, bool $another = false): TournamentTeam
    {
        $typed = new TeamName($name);

        return $this->beforeDraw(function () use ($typed, $team, $another): TournamentTeam {
            $team ??= $typed->known() ?? $this->create($typed, $another);
            $sponsor = $typed->sponsorFor($team);

            $entry = $this->tournament->registrations()
                ->where('team_id', $team->id)
                ->where('is_reentry', false)
                ->first();

            if ($entry === null) {
                return TournamentTeam::create([
                    'tournament_id' => $this->tournament->id,
                    'team_id' => $team->id,
                    'sponsor' => $sponsor,
                    'is_reentry' => false,
                    'status' => RegistrationStatus::Registered,
                    'registered_by' => $this->user->id,
                ]);
            }

            if ($entry->status === RegistrationStatus::Registered) {
                throw new RegistrationException("Ekipa {$team->name} je već na spisku.");
            }

            $entry->update(['status' => RegistrationStatus::Registered, 'sponsor' => $sponsor]);

            return $entry;
        });
    }

    /**
     * Sponsor in the name at this tournament; the points go to the team's own name. After the draw
     * a name can only be extended (čl. 5.4), and at the Finale a team uses only a name it already
     * had this season (čl. 7.4).
     */
    public function setSponsor(TournamentTeam $entry, ?string $sponsor): void
    {
        $sponsor = TeamName::sponsor($sponsor);

        $this->change(function () use ($entry, $sponsor): void {
            $current = $entry->refresh()->sponsor;

            if ($this->tournament->matches()->exists() && $current !== null && ! str_starts_with((string) $sponsor, $current)) {
                throw new RegistrationException('Poslije žrijeba se ime ekipe ne mijenja, može se samo dopuniti (čl. 5.4).');
            }

            if ($this->tournament->isFinals() && $sponsor !== null && ! in_array($sponsor, $this->sponsorsOfSeason($entry), true)) {
                throw new RegistrationException('Na Finalu ekipa koristi samo ime koje je imala u toku sezone (čl. 7.4).');
            }

            // The re-entry of the same team has the same name.
            $this->tournament->registrations()->where('team_id', $entry->team_id)->update(['sponsor' => $sponsor]);
        });
    }

    /** @return list<string> */
    private function sponsorsOfSeason(TournamentTeam $entry): array
    {
        $sponsors = TournamentTeam::query()
            ->where('team_id', $entry->team_id)
            ->whereNotNull('sponsor')
            ->whereHas('tournament', fn ($query) => $query
                ->where('season_id', $this->tournament->season_id)
                ->whereKeyNot($this->tournament->id))
            ->pluck('sponsor')
            ->map(fn ($sponsor): string => (string) $sponsor)
            ->all();

        return array_values(array_unique($sponsors));
    }

    /** For a team that cancelled in time or was added by mistake (no penalty). */
    public function remove(TournamentTeam $entry): void
    {
        $this->beforeDraw(function () use ($entry): void {
            if ($entry->players()->exists()) {
                throw new RegistrationException('Ekipa ima igrače na spisku. Prvo ukloni igrače.');
            }

            EntryFees::ensureNotPaid($entry);
            $entry->delete();
        });
    }

    /** "Boss Star & ASKO" is saved as the team "Boss Star" (čl. 3.4), unless that is another team. */
    private function create(TeamName $typed, bool $another): Team
    {
        $base = new TeamName($typed->base());

        if ($base->known() === null) {
            return Team::create(['name' => $base->full, 'created_by' => $this->user->id]);
        }

        return $another
            ? Team::create(['name' => $typed->full, 'created_by' => $this->user->id])
            : $base->known();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function beforeDraw(callable $change): mixed
    {
        return $this->change(function () use ($change): mixed {
            if ($this->tournament->isFinals()) {
                throw new RegistrationException('Ekipe za Finale se uzimaju iz tabele lige, u dijelu Žrijeb.');
            }

            if ($this->tournament->matches()->exists()) {
                throw new RegistrationException('Žrijeb je već urađen, spisak ekipa se više ne može mijenjati.');
            }

            return $change();
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function change(callable $change): mixed
    {
        return DB::transaction(function () use ($change): mixed {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();

            if (! in_array($tournament->status, [TournamentStatus::Planned, TournamentStatus::InProgress], true)) {
                throw new RegistrationException('Turnir je predan i više se ne može mijenjati.');
            }

            return $change();
        });
    }
}
