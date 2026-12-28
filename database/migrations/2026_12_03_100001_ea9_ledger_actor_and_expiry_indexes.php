<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * EA-9 (P-03): the abuse checks and pair decay ask "who accepted, verified or approved this award" by reading three keys of the
 * entry's JSON `meta`. With no index every check scans the person's or the day's awards, and the cost grows with the ledger.
 * An expression index per key, matching the exact expression the query builder writes, lets the database answer from the index.
 *
 * Indexes do not change a row, so the append-only guard and the hash chain are untouched. MySQL is not a production driver for this
 * app and is left alone.
 */
return new class extends Migration
{
    private const KEYS = ['accepted_by', 'verified_by', 'approved_by'];

    public function up(): void
    {
        $driver = DB::getDriverName();

        foreach (self::KEYS as $key) {
            $name = 'ledger_entries_meta_'.$key.'_index';
            $expression = match ($driver) {
                'sqlite' => 'json_extract("meta", \'$."'.$key.'"\')',
                'pgsql' => '("meta"->>\''.$key.'\')',
                default => null,
            };

            if ($expression === null) {
                continue;
            }

            DB::statement('CREATE INDEX IF NOT EXISTS '.$name.' ON ledger_entries ('.$expression.', created_at)');
        }

        // The expiry jobs read the lots that expire soonest.
        DB::statement('CREATE INDEX IF NOT EXISTS ledger_entries_type_expires_at_index ON ledger_entries (type, expires_at)');
    }

    public function down(): void
    {
        // MariaDB and MySQL name the table too.
        $on = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? ' ON ledger_entries' : '';

        foreach (self::KEYS as $key) {
            DB::statement('DROP INDEX IF EXISTS ledger_entries_meta_'.$key.'_index'.$on);
        }
        DB::statement('DROP INDEX IF EXISTS ledger_entries_type_expires_at_index'.$on);
    }
};
