<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_teams', function (Blueprint $table) {
            // Added to the team's name at this tournament only (čl. 5.4): "Boss Star & Autoservis ASKO".
            $table->string('sponsor')->nullable()->after('team_id');
        });
    }

    public function down(): void
    {
        Schema::table('tournament_teams', function (Blueprint $table) {
            $table->dropColumn('sponsor');
        });
    }
};
