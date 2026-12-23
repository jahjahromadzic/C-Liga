<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_teams', function (Blueprint $table) {
            // Entry fee (kotizacija) of this registration: when it was paid and who took the money.
            $table->timestamp('entry_fee_paid_at')->nullable();
            $table->foreignId('entry_fee_received_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tournament_teams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entry_fee_received_by');
            $table->dropColumn('entry_fee_paid_at');
        });
    }
};
