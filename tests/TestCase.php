<?php

namespace Tests;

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
}
