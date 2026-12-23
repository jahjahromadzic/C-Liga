<?php

namespace App\League;

use App\Enums\RegistrationStatus;
use App\Enums\TournamentStatus;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Teams of a tournament, entered before the draw — docs/LEAGUE_RULES.md, section 12.
 *
 * Everything here is possible only until the draw: after it the teams are fixed.
 */
final class TeamRegistration
{
    public function __construct(
        private readonly Tournament $tournament,
        private readonly User $user,
    ) {}

    public function register(string $name): TournamentTeam
    {
        $name = Str::squish($name);

        return $this->beforeDraw(function () use ($name): TournamentTeam {
            $team = Team::query()->whereRaw('lower(name) = lower(?)', [$name])->first()
                ?? Team::create(['name' => $name, 'created_by' => $this->user->id]);

            $entry = $this->tournament->registrations()
                ->where('team_id', $team->id)
                ->where('is_reentry', false)
                ->first();

            if ($entry === null) {
                return TournamentTeam::create([
                    'tournament_id' => $this->tournament->id,
                    'team_id' => $team->id,
                    'is_reentry' => false,
                    'status' => RegistrationStatus::Registered,
                    'registered_by' => $this->user->id,
                ]);
            }

            if ($entry->status === RegistrationStatus::Registered) {
                throw new RegistrationException("Ekipa {$team->name} je već na spisku.");
            }

            $entry->update(['status' => RegistrationStatus::Registered]);

            return $entry;
        });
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

    /**
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function beforeDraw(callable $change): mixed
    {
        return DB::transaction(function () use ($change): mixed {
            $tournament = Tournament::query()->whereKey($this->tournament->id)->lockForUpdate()->firstOrFail();

            if (! in_array($tournament->status, [TournamentStatus::Planned, TournamentStatus::InProgress], true)) {
                throw new RegistrationException('Turnir je predan i više se ne može mijenjati.');
            }

            if ($tournament->matches()->exists()) {
                throw new RegistrationException('Žrijeb je već urađen, spisak ekipa se više ne može mijenjati.');
            }

            return $change();
        });
    }
}
