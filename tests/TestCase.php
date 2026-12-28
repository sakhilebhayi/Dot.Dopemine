<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * Test fixtures only: rewrite ledger rows (backdate an entry, move an expiry) with the database's append-only
     * guard lifted for the duration of `$change` and put back afterwards. Production code never does this; the
     * guard is there precisely so it cannot. The rewritten rows no longer match their hash chain, which is fine for
     * tests that are not about the chain.
     */
    protected function rewriteLedgerForTest(callable $change): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->rewriteLedgerOnMariaDb($change);

            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS ledger_entries_no_update; DROP TRIGGER IF EXISTS ledger_entries_no_delete;');

        try {
            $change();
        } finally {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries
                BEGIN SELECT RAISE(ABORT, 'The points ledger is append-only: entries cannot be changed.'); END;
                CREATE TRIGGER ledger_entries_no_delete BEFORE DELETE ON ledger_entries
                BEGIN SELECT RAISE(ABORT, 'The points ledger is append-only: entries cannot be deleted.'); END;
                SQL);
        }
    }

    /**
     * MariaDB saves everything when a trigger comes or goes, so the test's rows would stay behind: the next test starts with new tables.
     */
    private function rewriteLedgerOnMariaDb(callable $change): void
    {
        $guards = collect(DB::select("select trigger_name as name, event_manipulation as event, action_statement as body from information_schema.triggers where trigger_schema = database() and event_object_table = 'ledger_entries'"));
        $this->assertCount(2, $guards);
        RefreshDatabaseState::$migrated = false;
        $guards->each(fn (object $guard) => DB::unprepared("DROP TRIGGER {$guard->name}"));

        try {
            $change();
        } finally {
            $guards->each(fn (object $guard) => DB::unprepared("CREATE TRIGGER {$guard->name} BEFORE {$guard->event} ON ledger_entries FOR EACH ROW {$guard->body}"));

            if (DB::transactionLevel() > 0 && ! DB::getPdo()->inTransaction()) {
                DB::getPdo()->beginTransaction();
            }
        }
    }
}
