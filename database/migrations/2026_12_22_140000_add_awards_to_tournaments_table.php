<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The best individuals of a tournament, as on the "Karton turnira". All are optional:
 * in 2026 most tournaments had no fair play team.
 */
return new class extends Migration
{
    private const array PLAYERS = ['top_scorer_id', 'best_player_id', 'best_goalkeeper_id'];

    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            foreach (self::PLAYERS as $column) {
                $table->foreignId($column)->nullable()->constrained('players')->nullOnDelete();
            }

            $table->foreignId('fair_play_team_id')->nullable()->constrained('teams')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            foreach ([...self::PLAYERS, 'fair_play_team_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
        });
    }
};
