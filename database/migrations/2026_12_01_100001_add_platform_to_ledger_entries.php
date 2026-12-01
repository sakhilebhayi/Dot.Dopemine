<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EA-1 (S-05): which platform an award (and the reversal of it) belongs to, so a reversal from one platform can never
 * take back another platform's award that happens to carry the same contribution reference. Until now InfoDot was the
 * only platform that could award, so every existing entry with a contribution reference is InfoDot's: the backfill
 * says so. This is a one-off schema change, not an edit of any entry's points, rule or history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->string('platform', 32)->nullable()->after('contribution_ref');
            $table->index(['platform', 'contribution_ref']);
        });

        DB::table('ledger_entries')->whereNotNull('contribution_ref')->update(['platform' => 'infodot']);
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropIndex(['platform', 'contribution_ref']);
            $table->dropColumn('platform');
        });
    }
};
