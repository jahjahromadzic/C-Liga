<?php

namespace App\Models;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A single match (utakmica). Named GameMatch because "match" is a reserved word in PHP.
 *
 * @property MatchStage $stage
 * @property MatchResultType $result_type
 * @property MatchStatus $status
 * @property int|null $absent_entry_id the team that did not come (the result is an awarded one)
 */
#[Fillable([
    'tournament_id', 'group_id', 'stage', 'round', 'match_no', 'scheduled_at',
    'home_entry_id', 'away_entry_id', 'home_score', 'away_score',
    'home_penalties', 'away_penalties', 'home_fouls', 'away_fouls', 'result_type', 'winner_entry_id', 'absent_entry_id', 'status', 'notes',
])]
class GameMatch extends Model
{
    protected $table = 'matches';

    protected function casts(): array
    {
        return [
            'stage' => MatchStage::class,
            'result_type' => MatchResultType::class,
            'status' => MatchStatus::class,
            'round' => 'integer',
            'match_no' => 'integer',
            'scheduled_at' => 'datetime',
            'home_score' => 'integer',
            'away_score' => 'integer',
            'home_penalties' => 'integer',
            'away_penalties' => 'integer',
            'home_fouls' => 'integer',
            'away_fouls' => 'integer',
        ];
    }

    /**
     * Finished, then opened again to fix a detail after the tournament went on with its result.
     * It keeps the winner meanwhile, and guests still see the old result.
     */
    public function isBeingCorrected(): bool
    {
        return $this->status === MatchStatus::InProgress && $this->winner_entry_id !== null;
    }

    /** @return BelongsTo<Tournament, $this> */
    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    /** @return BelongsTo<TournamentGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(TournamentGroup::class, 'group_id');
    }

    /**
     * Home side: a registration (entry) of this tournament.
     *
     * @return BelongsTo<TournamentTeam, $this>
     */
    public function homeEntry(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class, 'home_entry_id');
    }

    /**
     * Away side; null when the home entry has a bye (slobodna ekipa).
     *
     * @return BelongsTo<TournamentTeam, $this>
     */
    public function awayEntry(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class, 'away_entry_id');
    }

    /**
     * Winner, also after 6 m penalties. For a bye this is the home entry.
     *
     * @return BelongsTo<TournamentTeam, $this>
     */
    public function winnerEntry(): BelongsTo
    {
        return $this->belongsTo(TournamentTeam::class, 'winner_entry_id');
    }

    /** @return HasMany<Goal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class, 'match_id');
    }

    /** @return HasMany<Card, $this> */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class, 'match_id');
    }

    public function isBye(): bool
    {
        return $this->result_type === MatchResultType::Bye || $this->away_entry_id === null;
    }

    public function isForfeit(): bool
    {
        return $this->result_type === MatchResultType::Forfeit;
    }

    public function wentToPenalties(): bool
    {
        return $this->home_penalties !== null && $this->away_penalties !== null;
    }

    /** Team fouls (čl. 18) were entered for both teams. */
    public function hasFouls(): bool
    {
        return $this->home_fouls !== null && $this->away_fouls !== null;
    }
}
