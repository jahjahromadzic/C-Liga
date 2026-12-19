<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A team may enter one knockout tournament twice: its first registration and,
 * after losing round 1, one re-entry (dodatna prijava, čl. 6.6). Both play their
 * own matches, so matches now point to the registration (entry), not to the team.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Remove the old team-based links from matches first: they depend on
        //    the (tournament_id, team_id) unique key that changes below.
        Schema::table('matches', function (Blueprint $table) {
            $table->dropForeign(['tournament_id', 'home_team_id']);
            $table->dropForeign(['tournament_id', 'away_team_id']);
            $table->dropForeign(['winner_team_id']);
        });

        DB::statement('ALTER TABLE matches DROP CONSTRAINT matches_different_teams_check');
        DB::statement('ALTER TABLE matches DROP CONSTRAINT matches_winner_is_a_team_check');

        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn(['home_team_id', 'away_team_id', 'winner_team_id']);
        });

        // 2. Registrations: a team may now have a first entry and one re-entry.
        Schema::table('tournament_teams', function (Blueprint $table) {
            $table->dropUnique(['tournament_id', 'team_id']);
            $table->dropColumn('has_reentry');
        });

        Schema::table('tournament_teams', function (Blueprint $table) {
            $table->boolean('is_reentry')->default(false)->after('group_id');
            $table->foreignId('reentry_of_id')->nullable()->after('is_reentry')
                ->constrained('tournament_teams')->cascadeOnDelete();

            // One first registration and at most one re-entry per team and tournament.
            $table->unique(['tournament_id', 'team_id', 'is_reentry']);
        });

        DB::statement('ALTER TABLE tournament_teams ADD CONSTRAINT tournament_teams_reentry_check
            CHECK (is_reentry = (reentry_of_id IS NOT NULL))');

        // 3. Matches point to registrations (entries) of the same tournament.
        Schema::table('matches', function (Blueprint $table) {
            $table->unsignedBigInteger('home_entry_id')->after('scheduled_at');
            $table->unsignedBigInteger('away_entry_id')->nullable()->after('home_entry_id'); // null = bye
            $table->unsignedBigInteger('winner_entry_id')->nullable()->after('result_type');

            $table->foreign(['home_entry_id', 'tournament_id'])
                ->references(['id', 'tournament_id'])->on('tournament_teams')->restrictOnDelete();
            $table->foreign(['away_entry_id', 'tournament_id'])
                ->references(['id', 'tournament_id'])->on('tournament_teams')->restrictOnDelete();
            $table->foreign(['winner_entry_id', 'tournament_id'])
                ->references(['id', 'tournament_id'])->on('tournament_teams')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE matches ADD CONSTRAINT matches_different_entries_check
            CHECK (home_entry_id <> away_entry_id)');
        DB::statement('ALTER TABLE matches ADD CONSTRAINT matches_winner_is_an_entry_check
            CHECK (winner_entry_id IS NULL OR winner_entry_id IN (home_entry_id, away_entry_id))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE matches DROP CONSTRAINT matches_different_entries_check');
        DB::statement('ALTER TABLE matches DROP CONSTRAINT matches_winner_is_an_entry_check');

        Schema::table('matches', function (Blueprint $table) {
            $table->dropForeign(['home_entry_id', 'tournament_id']);
            $table->dropForeign(['away_entry_id', 'tournament_id']);
            $table->dropForeign(['winner_entry_id', 'tournament_id']);
            $table->dropColumn(['home_entry_id', 'away_entry_id', 'winner_entry_id']);
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->unsignedBigInteger('home_team_id')->after('scheduled_at');
            $table->unsignedBigInteger('away_team_id')->nullable()->after('home_team_id');
            $table->foreignId('winner_team_id')->nullable()->after('result_type')
                ->constrained('teams')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE tournament_teams DROP CONSTRAINT tournament_teams_reentry_check');

        Schema::table('tournament_teams', function (Blueprint $table) {
            $table->dropUnique(['tournament_id', 'team_id', 'is_reentry']);
            $table->dropForeign(['reentry_of_id']);
            $table->dropColumn(['is_reentry', 'reentry_of_id']);
            $table->boolean('has_reentry')->default(false);
            $table->unique(['tournament_id', 'team_id']);
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->foreign(['tournament_id', 'home_team_id'])
                ->references(['tournament_id', 'team_id'])->on('tournament_teams')->restrictOnDelete();
            $table->foreign(['tournament_id', 'away_team_id'])
                ->references(['tournament_id', 'team_id'])->on('tournament_teams')->restrictOnDelete();
        });
    }
};
