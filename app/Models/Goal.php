<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * team_id is the team that got the goal; player_id is empty for own goals and unknown scorers.
 *
 * @property int|null $player_id
 * @property int $entry_no
 */
#[Fillable(['match_id', 'player_id', 'team_id', 'minute', 'is_own_goal', 'entry_no'])]
class Goal extends Model
{
    protected function casts(): array
    {
        return [
            'minute' => 'integer',
            'is_own_goal' => 'boolean',
            'entry_no' => 'integer',
        ];
    }

    /** @return BelongsTo<GameMatch, $this> */
    public function match(): BelongsTo
    {
        return $this->belongsTo(GameMatch::class, 'match_id');
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
