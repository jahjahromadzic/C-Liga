<?php

namespace App\Models;

use App\Enums\RegistrationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A team's registration for one tournament (prijava ekipe), also called an entry.
 * A team may have two: its first registration and one re-entry (dodatna prijava, čl. 6.6).
 * Matches point to entries, so the two runs are kept apart.
 * Extends Pivot so it can also be used as the pivot of Team ↔ Tournament.
 *
 * @property RegistrationStatus $status
 * @property bool $is_reentry
 */
#[Fillable([
    'tournament_id', 'team_id', 'group_id', 'group_position', 'is_reentry', 'reentry_of_id', 'seed', 'status',
    'placement', 'round_reached', 'points', 'registered_by',
])]
class TournamentTeam extends Pivot
{
    protected $table = 'tournament_teams';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'is_reentry' => 'boolean',
            'seed' => 'integer',
            'group_position' => 'integer',
            'placement' => 'integer',
            'round_reached' => 'integer',
            'points' => 'integer',
        ];
    }

    /** @return BelongsTo<Tournament, $this> */
    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<TournamentGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(TournamentGroup::class, 'group_id');
    }

    /** Team name; a re-entry is marked with *, as in the league's tables. */
    public function displayName(): string
    {
        return $this->team?->name.($this->is_reentry ? ' *' : '');
    }

    /**
     * Roster: players registered for this team at this tournament.
     *
     * @return HasMany<TournamentPlayer, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(TournamentPlayer::class, 'tournament_team_id');
    }

    /**
     * For a re-entry: the team's first registration at the same tournament.
     *
     * @return BelongsTo<TournamentTeam, $this>
     */
    public function reentryOf(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class, 'reentry_of_id');
    }

    /** @return BelongsTo<User, $this> */
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
