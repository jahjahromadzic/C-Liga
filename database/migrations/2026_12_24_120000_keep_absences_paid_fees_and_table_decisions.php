<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            // The team that did not come, so an awarded result is not taken as proof that it was there.
            $table->foreignId('absent_entry_id')->nullable()->constrained('tournament_teams')->nullOnDelete();
        });

        DB::statement("UPDATE matches SET absent_entry_id = CASE WHEN winner_entry_id = home_entry_id THEN away_entry_id ELSE home_entry_id END
            WHERE id IN (SELECT match_id FROM charges WHERE type = 'no_show')");

        Schema::table('tournament_teams', function (Blueprint $table) {
            // What was really paid: the price at the tournament may be changed later.
            $table->decimal('entry_fee_paid_amount', 10, 2)->nullable();
        });

        DB::statement('UPDATE tournament_teams SET entry_fee_paid_amount = CASE WHEN is_reentry THEN tournaments.reentry_fee ELSE tournaments.entry_fee END
            FROM tournaments WHERE tournaments.id = tournament_teams.tournament_id AND entry_fee_paid_at IS NOT NULL');

        Schema::table('seasons', function (Blueprint $table) {
            // Team ids, better first: decided by a play-off or the Radna grupa when all rules of čl. 5.6 are equal.
            $table->json('tie_order')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seasons', fn (Blueprint $table) => $table->dropColumn('tie_order'));
        Schema::table('tournament_teams', fn (Blueprint $table) => $table->dropColumn('entry_fee_paid_amount'));
        Schema::table('matches', fn (Blueprint $table) => $table->dropConstrainedForeignId('absent_entry_id'));
    }
};
