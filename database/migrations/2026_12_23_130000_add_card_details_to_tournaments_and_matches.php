<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the Karton turnira needs and was not entered anywhere yet. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->string('organizer_president')->nullable();  // predsjednik organizacionog odbora
            $table->string('referees')->nullable();             // suci, as one text
            $table->string('leader')->nullable();               // voditelj turnira
            $table->string('timekeeper')->nullable();           // osoba na semaforu
            $table->string('medical_staff')->nullable();        // sanitet
            $table->string('extras')->nullable();               // vatromet, tombola, revijalna utakmica...
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->unsignedSmallInteger('home_fouls')->nullable();  // timski prekršaji, čl. 18
            $table->unsignedSmallInteger('away_fouls')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn(['home_fouls', 'away_fouls']);
        });

        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn(['organizer_president', 'referees', 'leader', 'timekeeper', 'medical_staff', 'extras']);
        });
    }
};
