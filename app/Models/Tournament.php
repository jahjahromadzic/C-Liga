<?php

namespace App\Models;

use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property TournamentType $type
 * @property TournamentFormat $format
 * @property TournamentStatus $status
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $approved_at
 * @property int|null $top_scorer_id
 * @property int|null $best_player_id
 * @property int|null $best_goalkeeper_id
 * @property int|null $fair_play_team_id
 */
#[Fillable([
    'season_id', 'delegate_id', 'ordinal', 'type', 'format', 'name', 'location',
    'starts_on', 'ends_on', 'organizer_name', 'organizer_phone', 'prize_fund',
    'first_prize', 'entry_fee', 'reentry_fee', 'charity_amount', 'match_minutes',
    'status', 'notes', 'top_scorer_id', 'best_player_id', 'best_goalkeeper_id', 'fair_play_team_id',
    'organizer_president', 'referees', 'leader', 'timekeeper', 'medical_staff', 'extras',
])]
class Tournament extends Model
{
    /** From 2 x 10 to 2 x 15 minutes (čl. 6.15). */
    public const array MATCH_MINUTES = [
        20 => '2 x 10 minuta',
        22 => '2 x 11 minuta',
        24 => '2 x 12 minuta',
        26 => '2 x 13 minuta',
        28 => '2 x 14 minuta',
        30 => '2 x 15 minuta',
    ];

    protected function casts(): array
    {
        return [
            'type' => TournamentType::class,
            'format' => TournamentFormat::class,
            'status' => TournamentStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'prize_fund' => 'decimal:2',
            'entry_fee' => 'decimal:2',
            'reentry_fee' => 'decimal:2',
            'first_prize' => 'decimal:2',
            'charity_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return BelongsTo<User, $this> */
    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<TournamentGroup, $this> */
    public function groups(): HasMany
    {
        return $this->hasMany(TournamentGroup::class)->orderBy('name');
    }

    /**
     * Team registrations for this tournament (prijave ekipa).
     *
     * @return HasMany<TournamentTeam, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(TournamentTeam::class);
    }

    /**
     * Teams registered for this tournament.
     *
     * @return BelongsToMany<Team, $this, TournamentTeam>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'tournament_teams')
            ->using(TournamentTeam::class)
            ->withPivot(['id', 'status', 'placement', 'round_reached', 'points'])
            ->withTimestamps();
    }

    /**
     * All players on all rosters at this tournament.
     *
     * @return HasMany<TournamentPlayer, $this>
     */
    public function rosterEntries(): HasMany
    {
        return $this->hasMany(TournamentPlayer::class);
    }

    public function isFinals(): bool
    {
        return $this->type === TournamentType::Finals;
    }

    public function isApproved(): bool
    {
        return $this->status === TournamentStatus::Approved;
    }

    /** The delegate has sent it to the admin; from then on only the admin changes it. */
    public function isHandedOver(): bool
    {
        return in_array($this->status, [TournamentStatus::Submitted, TournamentStatus::Approved], true);
    }

    /** @return HasMany<GameMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(GameMatch::class)->orderBy('match_no');
    }
}
