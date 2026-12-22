<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            // Empty for an own goal, or when nobody knows who scored.
            $table->unsignedBigInteger('player_id')->nullable()->change();
            // Order of entry within the match, shared by goals and cards ("Poništi zadnje").
            $table->unsignedSmallInteger('entry_no')->default(0);
        });

        Schema::table('cards', function (Blueprint $table) {
            $table->unsignedSmallInteger('entry_no')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->dropColumn('entry_no');
        });

        Schema::table('goals', function (Blueprint $table) {
            $table->dropColumn('entry_no');
            $table->unsignedBigInteger('player_id')->nullable(false)->change();
        });
    }
};
