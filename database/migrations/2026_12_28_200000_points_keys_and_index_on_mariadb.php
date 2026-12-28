<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Only for MariaDB and MySQL; SQLite and PostgreSQL already work this way.
 *
 *  - Keys and references that other platforms choose are compared letter for letter: `abc` and `ABC` are two requests, not one.
 *  - A contribution's reference takes the 160 letters the intake accepts. SQLite never enforced the 128 of the first migration.
 *  - An index for "awards made today", which the approver limits read. The indexes on the entries' JSON exist on SQLite and PostgreSQL only.
 */
return new class extends Migration
{
    private const EXACT = 'utf8mb4_bin';

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->string('idempotency_key', 191)->collation(self::EXACT)->change();
            $table->string('contribution_ref', 160)->collation(self::EXACT)->nullable()->change();
            $table->index(['type', 'created_at']);
        });
        Schema::table('contributions', function (Blueprint $table) {
            $table->string('ref', 160)->collation(self::EXACT)->change();
            $table->string('parent_ref', 255)->collation(self::EXACT)->nullable()->change();
        });
        Schema::table('redemptions', fn (Blueprint $table) => $table->string('idempotency_key', 120)->collation(self::EXACT)->change());
        Schema::table('reward_events', fn (Blueprint $table) => $table->string('event_id', 120)->collation(self::EXACT)->change());
    }

    public function down(): void
    {
        // Wider columns and exact comparison stay: going back could make two keys one, or cut a reference short.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('ledger_entries', fn (Blueprint $table) => $table->dropIndex(['type', 'created_at']));
        }
    }
};
