<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Checked by the admin" is dropped: the admin was not at the tournament and has no way to
 * know whether a team or a player is real.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['teams', 'players'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('is_verified');
            });
        }
    }

    public function down(): void
    {
        foreach (['teams', 'players'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('is_verified')->default(false);
            });
        }
    }
};
