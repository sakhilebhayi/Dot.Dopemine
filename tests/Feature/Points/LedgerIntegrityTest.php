<?php

namespace Tests\Feature\Points;

use App\Models\LedgerEntry;
use App\Models\Reward;
use App\Models\RewardRule;
use App\Services\Points\LedgerReconciler;
use App\Services\Points\PointsLedger;
use App\Services\Points\RewardRedemptions;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** EA-2 (S-04, S-06): the database refuses edits, every entry is chained, and reconciliation finds tampering. */
class LedgerIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private PointsLedger $ledger;

    private string $alice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(PointsLedger::class);
        $this->alice = (string) Str::uuid();
    }

    private function award(string $ref, string $key): LedgerEntry
    {
        return $this->ledger->award($this->alice, RewardRule::current('infodot.answer.accepted'), $ref, $key, approved: true, platform: 'infodot')->entry;
    }

    /** Every kind of entry: awards, a spend, a refund, a reversal and an expiry. */
    private function busyLedger(): void
    {
        $this->award('ref-1', 'evt-1');
        $second = $this->award('ref-2', 'evt-2');
        $this->award('ref-3', 'evt-3');

        $reward = Reward::create(['key' => 'r', 'title' => 'R', 'kind' => 'billing_credit', 'price_points' => 5, 'active' => true]);
        $redemption = app(RewardRedemptions::class)->redeem($this->alice, $reward, 'api:'.$this->alice.':k-1');
        app(RewardRedemptions::class)->fail($redemption, 'Could not deliver.');

        $this->ledger->reverse($second, 'Fraud', 'reverse:evt-9:'.$second->id);

        $this->travel(13)->months();
        $this->ledger->expireDue();
        $this->travelBack();
    }

    public function test_the_database_refuses_to_change_or_delete_a_ledger_entry(): void
    {
        $entry = $this->award('ref-1', 'evt-1');

        try {
            DB::table('ledger_entries')->where('id', $entry->id)->update(['points' => 1000]);
            $this->fail('An UPDATE of a ledger entry was accepted.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            DB::table('ledger_entries')->where('id', $entry->id)->delete();
            $this->fail('A DELETE of a ledger entry was accepted.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        $this->assertSame(10, (int) DB::table('ledger_entries')->where('id', $entry->id)->value('points'));
    }

    public function test_every_entry_is_chained_and_a_clean_ledger_reconciles(): void
    {
        $this->busyLedger();

        $entries = LedgerEntry::orderBy('id')->get();
        $this->assertGreaterThanOrEqual(8, $entries->count());
        $this->assertSame('', $entries->first()->prev_hash);
        foreach ($entries->slice(1)->values() as $i => $entry) {
            $this->assertSame($entries[$i]->hash, $entry->prev_hash, "entry {$entry->id} points at its predecessor");
        }
        $this->assertSame($entries->last()->hash, DB::table('ledger_accounts')->where('user_uuid', $this->alice)->value('head_hash'));

        $result = app(LedgerReconciler::class)->run();
        $this->assertTrue($result['ok'], json_encode($result['problems']));
        $this->artisan('points:reconcile')->assertSuccessful();
    }

    public function test_an_entry_changed_behind_the_applications_back_is_found(): void
    {
        $this->busyLedger();
        $victim = LedgerEntry::where('type', LedgerEntry::AWARD)->first();

        $this->rewriteLedgerForTest(fn () => DB::table('ledger_entries')->where('id', $victim->id)->update(['points' => 500]));

        $result = app(LedgerReconciler::class)->run();
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString("entry {$victim->id}", implode(' ', $result['problems']['chain']));
        $this->artisan('points:reconcile')->assertFailed();
    }

    public function test_an_entry_removed_behind_the_applications_back_is_found(): void
    {
        $this->busyLedger();
        $last = LedgerEntry::orderByDesc('id')->first();

        $this->rewriteLedgerForTest(fn () => DB::table('ledger_entries')->where('id', $last->id)->delete());

        $this->assertNotEmpty(app(LedgerReconciler::class)->run()['problems']['chain'] ?? []);
    }

    public function test_an_overdrawn_lot_and_an_orphan_spend_are_found(): void
    {
        $lot = $this->award('ref-1', 'evt-1');
        $this->ledger->redeem($this->alice, 10, 'spend-1');

        $this->rewriteLedgerForTest(function () use ($lot): void {
            DB::table('ledger_entries')->insert(['uuid' => (string) Str::uuid(), 'user_uuid' => $this->alice, 'type' => 'redeem', 'points' => -5, 'lot_id' => $lot->id, 'idempotency_key' => 'forged-1', 'created_at' => now()]);
            DB::table('ledger_entries')->insert(['uuid' => (string) Str::uuid(), 'user_uuid' => (string) Str::uuid(), 'type' => 'redeem', 'points' => -1, 'lot_id' => $lot->id, 'idempotency_key' => 'forged-2', 'created_at' => now()]);
        });

        $problems = app(LedgerReconciler::class)->run()['problems'];
        $this->assertNotEmpty($problems['overdrawn'] ?? []);
        $this->assertNotEmpty($problems['lots'] ?? []);
        $this->assertNotEmpty($problems['chain'] ?? []);
    }

    public function test_the_account_lock_is_only_taken_inside_a_transaction(): void
    {
        $this->expectException(HttpException::class);

        // RefreshDatabase wraps each test in a transaction: leave it to prove the guard.
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        $this->ledger->lockAccount($this->alice);
    }

    public function test_guardian_reports_the_ledger_and_turns_critical_on_tampering(): void
    {
        config(['guardian.token' => 'g-token']);
        $this->award('ref-1', 'evt-1');

        $this->getJson('/guardian/health', ['Authorization' => 'Bearer g-token'])->assertOk()
            ->assertJsonPath('checks.points_ledger.status', 'healthy');

        $this->rewriteLedgerForTest(fn () => DB::table('ledger_entries')->update(['points' => 99]));
        app(LedgerReconciler::class)->run();

        $this->getJson('/guardian/health', ['Authorization' => 'Bearer g-token'])->assertOk()
            ->assertJsonPath('checks.points_ledger.status', 'critical');
    }
}
