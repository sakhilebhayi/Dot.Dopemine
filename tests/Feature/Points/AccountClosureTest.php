<?php

namespace Tests\Feature\Points;

use App\Exceptions\Points\RewardNotAvailable;
use App\Models\LedgerEntry;
use App\Models\Reward;
use App\Models\RewardRule;
use App\Services\Points\ClosedAccounts;
use App\Services\Points\IngestSignature;
use App\Services\Points\PointsLedger;
use App\Services\Points\RewardRedemptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** EA-4 (D-02): `infodot.user.closed` tombstones a uuid; nothing is paid, spent or delivered for it again. */
class AccountClosureTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'closure-secret';

    private string $alice;

    protected function setUp(): void
    {
        parent::setUp();
        config(['points.ingest.secrets.infodot' => self::SECRET]);
        $this->alice = (string) Str::uuid();
    }

    /** @param  array<string, mixed>  $event */
    private function send(array $event): TestResponse
    {
        $body = (string) json_encode($event + ['occurred_at' => now()->toIso8601String()]);
        $timestamp = (string) now()->timestamp;
        $nonce = Str::random(32);

        return $this->call('POST', '/api/ingest/contributions', [], [], [], [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            'HTTP_X_INFODOT_TIMESTAMP' => $timestamp, 'HTTP_X_INFODOT_NONCE' => $nonce, 'HTTP_X_INFODOT_SIGNATURE_VERSION' => '2',
            'HTTP_X_INFODOT_SIGNATURE' => 'sha256='.hash_hmac('sha256', IngestSignature::canonicalV2($timestamp, $nonce, 'POST', '/api/ingest/contributions', [], $body), self::SECRET),
        ], $body);
    }

    private function close(string $uuid): TestResponse
    {
        return $this->send(['event_id' => 'infodot.user.closed:'.$uuid, 'type' => 'infodot.user.closed', 'user_uuid' => $uuid, 'contribution_ref' => 'account:'.$uuid]);
    }

    public function test_closing_withdraws_pending_deliveries_and_keeps_the_ledger(): void
    {
        $ledger = app(PointsLedger::class);
        $lot = $ledger->award($this->alice, RewardRule::current('infodot.answer.accepted'), 'ref-1', 'evt-1', approved: true, platform: 'infodot')->entry;
        DB::table('expiry_warnings')->insert(['lot_id' => $lot->id, 'user_uuid' => $this->alice, 'points' => 10, 'warned_at' => now(), 'status' => 'pending']);

        $this->close($this->alice)->assertStatus(202)->assertJsonPath('status', 'closed');

        $this->assertTrue(ClosedAccounts::isClosed($this->alice));
        $this->assertSame('moot', DB::table('expiry_warnings')->where('lot_id', $lot->id)->value('status'));
        $this->assertSame(1, LedgerEntry::where('user_uuid', $this->alice)->count(), 'the ledger is append-only and keeps its history');
        $this->close($this->alice)->assertOk()->assertJsonPath('status', 'duplicate');
    }

    public function test_a_closed_account_earns_approves_and_spends_nothing(): void
    {
        $bob = (string) Str::uuid();
        $ledger = app(PointsLedger::class);
        $ledger->award($this->alice, RewardRule::current('infodot.answer.accepted'), 'ref-0', 'evt-0', approved: true, platform: 'infodot');
        $this->send(['event_id' => 'p-1', 'type' => 'infodot.answer.published', 'user_uuid' => $bob, 'contribution_ref' => 'infodot:answer:b1', 'visibility' => 'public'])->assertStatus(202);

        $this->close($this->alice);

        $this->send(['event_id' => 'p-2', 'type' => 'infodot.answer.published', 'user_uuid' => $this->alice, 'contribution_ref' => 'infodot:answer:a1', 'visibility' => 'public'])
            ->assertStatus(202)->assertJsonPath('status', 'rejected');
        $this->send(['event_id' => 'p-3', 'type' => 'infodot.answer.accepted', 'user_uuid' => $bob, 'actor_uuid' => $this->alice, 'contribution_ref' => 'infodot:answer:b1'])
            ->assertStatus(202)->assertJsonPath('status', 'rejected');

        $reward = Reward::create(['key' => 'r', 'title' => 'R', 'kind' => 'billing_credit', 'price_points' => 5, 'active' => true]);
        $this->expectException(RewardNotAvailable::class);
        app(RewardRedemptions::class)->redeem($this->alice, $reward, 'api:'.$this->alice.':x-1');
    }

    public function test_no_new_expiry_heads_up_is_made_for_a_closed_account(): void
    {
        $ledger = app(PointsLedger::class);
        $lot = $ledger->award($this->alice, RewardRule::current('infodot.answer.accepted'), 'ref-1', 'evt-1', approved: true, platform: 'infodot')->entry;
        $this->rewriteLedgerForTest(fn () => DB::table('ledger_entries')->where('id', $lot->id)->update(['expires_at' => now()->addDays(10)]));
        $this->assertCount(1, $ledger->dueForExpiryWarning(30));

        $this->close($this->alice);

        $this->assertCount(0, $ledger->dueForExpiryWarning(30));
    }
}
