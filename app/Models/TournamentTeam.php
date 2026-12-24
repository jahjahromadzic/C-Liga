<?php

namespace App\Models;

use App\Enums\RegistrationStatus;
use App\League\TeamName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
 * @property string|null $sponsor
 * @property bool $is_reentry
 * @property int|null $reentry_of_id
 * @property CarbonImmutable|null $entry_fee_paid_at
 * @property int|null $entry_fee_received_by
 * @property string|null $entry_fee_paid_amount
 * @property-read int $roster_entry_id
 */
#[Fillable([
    'tournament_id', 'team_id', 'sponsor', 'group_id', 'group_position', 'is_reentry', 'reentry_of_id', 'seed', 'status',
    'placement', 'round_reached', 'points', 'registered_by', 'entry_fee_paid_at', 'entry_fee_received_by', 'entry_fee_paid_amount',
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
            'entry_fee_paid_at' => 'datetime',
            'entry_fee_paid_amount' => 'decimal:2',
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

    /** The name at this tournament, with the sponsor (čl. 5.4). The league table has the team's own name. */
    public function nameHere(): string
    {
        return (new TeamName((string) $this->team?->name))->with($this->sponsor);
    }

    /** nameHere(); a re-entry is marked with *, as in the league's tables. */
    public function displayName(): string
    {
        return $this->nameHere().($this->is_reentry ? ' *' : '');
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
     * Players who may play for this entry. A re-entry has no list of its own: the same team
     * plays with the players of its first registration (a player is on one list per tournament).
     *
     * @return HasMany<TournamentPlayer, $this>
     */
    public function roster(): HasMany
    {
        return $this->hasMany(TournamentPlayer::class, 'tournament_team_id', 'roster_entry_id');
    }

    /** @return Attribute<int, never> */
    protected function rosterEntryId(): Attribute
    {
        return Attribute::get(fn (): int => $this->is_reentry && $this->reentry_of_id !== null ? $this->reentry_of_id : $this->id);
    }

    /**
     * The given registrations together with their re-entries: all matches a list of players covers.
     *
     * @param  array<int, int>  $entryIds
     * @return list<int>
     */
    public static function withReentries(array $entryIds): array
    {
        return array_values(self::query()
            ->whereIn('id', $entryIds)
            ->orWhereIn('reentry_of_id', $entryIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all());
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

    /** @return BelongsTo<User, $this> */
    public function entryFeeReceiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entry_fee_received_by');
    }
}
