<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['first_name', 'last_name', 'birth_year', 'place', 'created_by', 'is_verified'])]
class Player extends Model
{
    protected function casts(): array
    {
        return [
            'birth_year' => 'integer',
            'is_verified' => 'boolean',
        ];
    }

    /**
     * $player->full_name → "Mujo Mujić"
     *
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }

    /**
     * Every roster entry of this player (one per tournament).
     *
     * @return HasMany<TournamentPlayer, $this>
     */
    public function rosterEntries(): HasMany
    {
        return $this->hasMany(TournamentPlayer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<Goal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    /** @return HasMany<Card, $this> */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    /** @return HasMany<Charge, $this> */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /** @return HasMany<Suspension, $this> */
    public function suspensions(): HasMany
    {
        return $this->hasMany(Suspension::class);
    }
}
