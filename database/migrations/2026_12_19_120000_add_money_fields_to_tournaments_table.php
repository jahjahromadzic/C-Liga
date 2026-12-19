<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money fields from the "Karton turnira" that the first schema did not have.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->decimal('reentry_fee', 10, 2)->nullable()->after('entry_fee');   // dokup (dodatna prijava, čl. 6.6)
            $table->decimal('first_prize', 10, 2)->nullable()->after('prize_fund');  // prva nagrada
            $table->decimal('charity_amount', 10, 2)->nullable()->after('first_prize'); // C-Duga, prikupljeno na turniru
        });
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn(['reentry_fee', 'first_prize', 'charity_amount']);
        });
    }
};
