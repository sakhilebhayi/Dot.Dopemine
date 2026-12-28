<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * EA-10: the (type, expires_at) index added in EA-9 made the hottest read worse on SQLite. With no table statistics the planner
 * picked it for the per-person lots query, which then walked every live lot of every person (72 ms against 0.1 ms at 510,000 rows).
 * The expiry job no longer needs it (it now walks the primary key and excludes settled lots), so it goes.
 *
 * ANALYZE writes the statistics the planner needs to choose well between the remaining indexes. SQLite never runs it on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MariaDB and MySQL name the table too.
        DB::statement('DROP INDEX IF EXISTS ledger_entries_type_expires_at_index'.(in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? ' ON ledger_entries' : ''));

        if (in_array(DB::getDriverName(), ['sqlite', 'pgsql'], true)) {
            DB::statement('ANALYZE');
        }
    }

    public function down(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS ledger_entries_type_expires_at_index ON ledger_entries (type, expires_at)');
    }
};
