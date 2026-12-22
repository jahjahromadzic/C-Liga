<?php

namespace App\Models;

use App\Enums\CardType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CardType $type
 * @property int $entry_no
 */
#[Fillable(['match_id', 'player_id', 'team_id', 'type', 'minute', 'entry_no'])]
class Card extends Model
{
    protected function casts(): array
    {
        return [
            'type' => CardType::class,
            'minute' => 'integer',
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
