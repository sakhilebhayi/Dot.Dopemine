<?php

use App\Services\Points\LedgerChain;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EA-2 (S-04, S-06): ledger integrity at the database level.
 *
 *  - `ledger_accounts`: one row per person, the lock every ledger write takes first (PointsLedger::lockAccount), and
 *    the head of the person's hash chain.
 *  - `prev_hash` / `hash` on every entry (LedgerChain). Existing entries are chained here, oldest first per person.
 *  - Triggers that refuse any UPDATE or DELETE of a ledger entry, whoever sends it (the model already refused; a
 *    query-builder statement, a console session or a stray migration did not). A later migration that genuinely has
 *    to change the table's shape drops the triggers, does its work and recreates them, in the same migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->uuid('user_uuid')->primary();
            $table->string('head_hash', 64)->default('');
            $table->unsignedInteger('entries')->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->string('prev_hash', 64)->nullable();
            $table->string('hash', 64)->nullable();
        });

        $heads = [];
        $counts = [];
        DB::table('ledger_entries')->orderBy('id')->chunk(500, function ($rows) use (&$heads, &$counts): void {
            foreach ($rows as $row) {
                $stored = (array) $row;
                $previous = $heads[$row->user_uuid] ?? '';
                $hash = LedgerChain::hash($previous, $stored);
                DB::table('ledger_entries')->where('id', $row->id)->update(['prev_hash' => $previous, 'hash' => $hash]);
                $heads[$row->user_uuid] = $hash;
                $counts[$row->user_uuid] = ($counts[$row->user_uuid] ?? 0) + 1;
            }
        });

        foreach ($heads as $uuid => $hash) {
            DB::table('ledger_accounts')->insert(['user_uuid' => $uuid, 'head_hash' => $hash, 'entries' => $counts[$uuid], 'updated_at' => now()]);
        }

        $this->createGuard();
    }

    public function down(): void
    {
        $this->dropGuard();

        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropColumn(['prev_hash', 'hash']);
        });
        Schema::dropIfExists('ledger_accounts');
    }

    private function createGuard(): void
    {
        match (DB::getDriverName()) {
            'sqlite' => DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries
                BEGIN SELECT RAISE(ABORT, 'The points ledger is append-only: entries cannot be changed.'); END;
                CREATE TRIGGER ledger_entries_no_delete BEFORE DELETE ON ledger_entries
                BEGIN SELECT RAISE(ABORT, 'The points ledger is append-only: entries cannot be deleted.'); END;
                SQL),
            'pgsql' => DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION ledger_entries_append_only() RETURNS trigger AS $$
                BEGIN RAISE EXCEPTION 'The points ledger is append-only: entries cannot be changed or deleted.'; END;
                $$ LANGUAGE plpgsql;
                CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries FOR EACH ROW EXECUTE FUNCTION ledger_entries_append_only();
                CREATE TRIGGER ledger_entries_no_delete BEFORE DELETE ON ledger_entries FOR EACH ROW EXECUTE FUNCTION ledger_entries_append_only();
                SQL),
            'mysql', 'mariadb' => collect(['UPDATE' => 'no_update', 'DELETE' => 'no_delete'])->each(fn (string $name, string $event) => DB::unprepared(
                "CREATE TRIGGER ledger_entries_{$name} BEFORE {$event} ON ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The points ledger is append-only.'"
            )),
            default => null,
        };
    }

    private function dropGuard(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ledger_entries_no_update'.(DB::getDriverName() === 'pgsql' ? ' ON ledger_entries' : ''));
        DB::unprepared('DROP TRIGGER IF EXISTS ledger_entries_no_delete'.(DB::getDriverName() === 'pgsql' ? ' ON ledger_entries' : ''));

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS ledger_entries_append_only()');
        }
    }
};
