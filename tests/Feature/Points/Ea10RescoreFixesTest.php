<?php

namespace Tests\Feature\Points;

use App\Models\LedgerEntry;
use App\Models\RewardRule;
use App\Services\Points\PointsLedger;
use Database\Seeders\RewardRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EA-10: the fixes for what the independent re-score reproduced.
 */
class Ea10RescoreFixesTest extends TestCase
{
    use RefreshDatabase;

    private PointsLedger $ledger;

    private string $alice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RewardRuleSeeder::class);
        $this->ledger = app(PointsLedger::class);
        $this->alice = (string) Str::uuid();
    }

    private function award(string $ref, ?string $user = null): void
    {
        $this->ledger->award($user ?? $this->alice, RewardRule::current('infodot.answer.published'), $ref, 'evt:'.$ref, null, [], true);
    }

    public function test_a_redemption_key_that_starts_with_another_key_and_a_colon_is_a_different_redemption(): void
    {
        $this->award('a1');
        $this->award('a2');

        $first = $this->ledger->redeem($this->alice, 3, 'abcdefgh:1');
        $second = $this->ledger->redeem($this->alice, 2, 'abcdefgh');

        $this->assertNotEmpty($first);
        $this->assertNotEmpty($second);
        $this->assertSame(5, abs((int) LedgerEntry::where('type', LedgerEntry::REDEEM)->sum('points')), 'both redemptions spent their own points');
        $this->assertSame(5, $this->ledger->balance($this->alice));
    }

    public function test_replaying_a_redemption_key_still_returns_the_same_entries_without_spending_again(): void
    {
        $this->award('b1');

        $first = $this->ledger->redeem($this->alice, 3, 'replay-key-1');
        $again = $this->ledger->redeem($this->alice, 3, 'replay-key-1');

        $this->assertSame(array_map(fn ($e) => $e->id, $first), array_map(fn ($e) => $e->id, $again));
        $this->assertSame(2, $this->ledger->balance($this->alice));
    }

    public function test_lots_that_already_expired_are_not_read_again_by_the_next_run(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->award("c$i", (string) Str::uuid());
        }
        $this->travelTo(now()->addMonths(13));

        $this->assertSame(5, $this->ledger->expireDue());

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $this->assertSame(0, $this->ledger->expireDue());
        $this->assertLessThanOrEqual(2, $queries, 'a night with nothing new to expire is one or two reads, not one per old lot');
    }

    public function test_sqlite_takes_the_write_lock_when_a_transaction_begins(): void
    {
        $config = config('database.connections.sqlite');

        $this->assertSame('IMMEDIATE', $config['transaction_mode']);
        $this->assertGreaterThanOrEqual(5000, (int) $config['busy_timeout']);
        $this->assertSame('wal', $config['journal_mode']);
    }
}
