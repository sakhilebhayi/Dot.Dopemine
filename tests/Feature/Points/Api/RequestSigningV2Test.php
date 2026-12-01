<?php

namespace Tests\Feature\Points\Api;

use App\Models\Contribution;
use App\Models\LedgerEntry;
use App\Models\Reward;
use App\Models\RewardRule;
use App\Services\Points\IngestSignature;
use App\Services\Points\PointsLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * EA-1 (S-01, S-03, S-05, S-08): a signature is only good for the request it was made for, once; a platform can only
 * do what it was granted; reversals stay inside their platform; idempotency prefixes are exact.
 */
class RequestSigningV2Test extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'infodot-secret-for-v2-tests';

    private string $alice;

    protected function setUp(): void
    {
        parent::setUp();
        config(['points.ingest.secrets.infodot' => self::SECRET]);
        $this->alice = (string) Str::uuid();
    }

    /**
     * Send a v2-signed request. `$signAs` lets a test sign one request and send another (a replay or substitution).
     *
     * @param  array<string, mixed>  $query
     * @param  array{method?: string, path?: string, query?: array<string, mixed>, body?: string, nonce?: string, timestamp?: int}  $signAs
     */
    private function v2(string $method, string $path, array $query = [], ?array $json = null, array $signAs = [], string $secret = self::SECRET): TestResponse
    {
        $body = $json === null ? '' : (string) json_encode($json);
        $timestamp = $signAs['timestamp'] ?? now()->timestamp;
        $nonce = $signAs['nonce'] ?? Str::random(32);
        $canonical = IngestSignature::canonicalV2((string) $timestamp, $nonce, $signAs['method'] ?? $method, $signAs['path'] ?? $path, $signAs['query'] ?? $query, $signAs['body'] ?? $body);
        $uri = $path.($query === [] ? '' : '?'.http_build_query($query));

        return $this->call($method, $uri, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_INFODOT_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_INFODOT_NONCE' => $nonce,
            'HTTP_X_INFODOT_SIGNATURE_VERSION' => '2',
            'HTTP_X_INFODOT_SIGNATURE' => 'sha256='.hash_hmac('sha256', $canonical, $secret),
        ], $body);
    }

    private function v1Get(string $uri): TestResponse
    {
        $timestamp = now()->timestamp;

        return $this->call('GET', $uri, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_INFODOT_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_INFODOT_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.', self::SECRET),
        ]);
    }

    public function test_a_v2_signed_request_is_accepted(): void
    {
        $this->v2('GET', '/api/points/rewards')->assertOk();
        $this->v2('GET', '/api/points/'.$this->alice)->assertOk()->assertJsonPath('balance', 0);
        $this->v2('GET', '/api/points/redemptions', ['user_uuid' => $this->alice])->assertOk();
    }

    public function test_the_same_nonce_is_refused_the_second_time(): void
    {
        $nonce = Str::random(32);

        $this->v2('GET', '/api/points/rewards', signAs: ['nonce' => $nonce])->assertOk();
        $this->v2('GET', '/api/points/rewards', signAs: ['nonce' => $nonce])->assertStatus(401)->assertJsonPath('code', 'invalid_signature');
    }

    public function test_a_signature_for_one_path_is_refused_on_another(): void
    {
        $this->v2('GET', '/api/points/'.$this->alice, signAs: ['path' => '/api/points/rewards'])->assertStatus(401);
    }

    public function test_a_signature_for_one_query_is_refused_for_another(): void
    {
        $bob = (string) Str::uuid();

        $this->v2('GET', '/api/points/redemptions', ['user_uuid' => $bob], signAs: ['query' => ['user_uuid' => $this->alice]])->assertStatus(401);
    }

    public function test_a_signature_for_one_method_or_body_is_refused_for_another(): void
    {
        $this->v2('POST', '/api/points/expiry-warnings/1/result', [], ['outcome' => 'delivered'], signAs: ['method' => 'GET'])->assertStatus(401);
        $this->v2('POST', '/api/points/expiry-warnings/1/result', [], ['outcome' => 'delivered'], signAs: ['body' => '{"outcome":"retry"}'])->assertStatus(401);
        $this->v2('POST', '/api/points/expiry-warnings/2/result', [], ['outcome' => 'delivered'], signAs: ['path' => '/api/points/expiry-warnings/1/result'])->assertStatus(401);
    }

    public function test_query_order_does_not_matter(): void
    {
        $this->v2('GET', '/api/points/expiry-warnings', ['limit' => 5, 'a' => 'b'], signAs: ['query' => ['a' => 'b', 'limit' => 5]])->assertOk();
    }

    public function test_a_stale_v2_signature_or_a_malformed_nonce_is_refused(): void
    {
        $this->v2('GET', '/api/points/rewards', signAs: ['timestamp' => now()->subMinutes(10)->timestamp])->assertStatus(401);
        $this->v2('GET', '/api/points/rewards', signAs: ['nonce' => 'short'])->assertStatus(401);
        $this->v2('GET', '/api/points/rewards', secret: 'wrong-secret')->assertStatus(401);
    }

    public function test_v1_is_accepted_only_while_the_migration_switch_is_on(): void
    {
        $this->v1Get('/api/points/rewards')->assertOk();

        config(['points.ingest.accept_v1' => false]);

        $this->v1Get('/api/points/rewards')->assertStatus(401);
        $this->v2('GET', '/api/points/rewards')->assertOk();
    }

    public function test_a_platform_can_only_use_the_capabilities_it_was_granted(): void
    {
        config(['points.ingest.capabilities.infodot' => ['award']]);
        Reward::create(['key' => 'r', 'title' => 'R', 'kind' => 'billing_credit', 'price_points' => 1, 'active' => true]);

        $this->v2('GET', '/api/points/'.$this->alice)->assertStatus(403)->assertJsonPath('code', 'forbidden_capability');
        $this->v2('GET', '/api/points/rewards')->assertStatus(403);
        $this->v2('POST', '/api/points/redemptions', [], ['user_uuid' => $this->alice, 'reward_id' => 1, 'idempotency_key' => 'k-00000001'])->assertStatus(403);
        $this->v2('GET', '/api/points/expiry-warnings')->assertStatus(403);
        $this->v2('GET', '/api/points/digests')->assertStatus(403);

        $this->v2('POST', '/api/ingest/contributions', [], [
            'event_id' => 'evt-cap-1', 'type' => 'infodot.answer.published', 'occurred_at' => now()->toIso8601String(),
            'user_uuid' => $this->alice, 'contribution_ref' => 'infodot:answer:cap-1', 'visibility' => 'public',
        ])->assertStatus(202);
    }

    public function test_a_platform_with_no_capabilities_listed_can_do_nothing(): void
    {
        config(['points.ingest.secrets.newplatform' => 'np-secret', 'points.ingest.capabilities.newplatform' => null]);

        $this->v2('GET', '/api/points/rewards', secret: 'np-secret')->assertStatus(403);
    }

    public function test_a_reversal_only_touches_the_reporting_platforms_awards(): void
    {
        $ledger = app(PointsLedger::class);
        $rule = RewardRule::current('infodot.answer.accepted');
        $award = $ledger->award($this->alice, $rule, 'shared-ref-1', 'evt-x-1', approved: true, platform: 'otherplatform')->entry;
        Contribution::create(['platform' => 'otherplatform', 'ref' => 'shared-ref-1', 'user_uuid' => $this->alice, 'kind' => 'answer', 'status' => 'rewarded', 'visibility' => 'public']);

        $this->v2('POST', '/api/ingest/contributions', [], [
            'event_id' => 'evt-rev-1', 'type' => 'infodot.contribution.reward_reversed', 'occurred_at' => now()->toIso8601String(),
            'user_uuid' => $this->alice, 'contribution_ref' => 'shared-ref-1',
        ])->assertStatus(202)->assertJsonPath('status', 'ignored');

        $this->assertSame(0, LedgerEntry::where('lot_id', $award->id)->where('type', LedgerEntry::REVERSE)->count());
        $this->assertSame(10, $ledger->balance($this->alice));
    }

    public function test_expired_nonces_are_swept_from_the_database_cache_and_live_ones_kept(): void
    {
        config(['cache.default' => 'database']);
        $prefix = (string) config('cache.prefix', '');
        \DB::table('cache')->insert([
            ['key' => $prefix.'points:nonce:infodot:old', 'value' => 'i:1;', 'expiration' => now()->subHour()->timestamp],
            ['key' => $prefix.'points:nonceXinfodot:other', 'value' => 'i:1;', 'expiration' => now()->subHour()->timestamp],
            ['key' => $prefix.'something-else', 'value' => 'i:1;', 'expiration' => now()->subHour()->timestamp],
        ]);

        // The sweep runs on about one request in a hundred; send enough that it certainly runs at least once.
        for ($i = 0; $i < 400 && \DB::table('cache')->where('key', $prefix.'points:nonce:infodot:old')->exists(); $i++) {
            $this->v2('GET', '/api/points/rewards')->assertOk();
        }

        $this->assertFalse(\DB::table('cache')->where('key', $prefix.'points:nonce:infodot:old')->exists());
        $this->assertTrue(\DB::table('cache')->where('key', $prefix.'points:nonceXinfodot:other')->exists(), 'only the exact prefix is swept');
        $this->assertTrue(\DB::table('cache')->where('key', $prefix.'something-else')->exists());
        $this->assertGreaterThan(0, \DB::table('cache')->where('key', 'like', $prefix.'points:nonce:infodot:%')->where('expiration', '>', now()->timestamp)->count(), 'live nonces stay');
    }

    public function test_an_idempotency_prefix_with_wildcard_characters_matches_only_itself(): void
    {
        $ledger = app(PointsLedger::class);
        $ledger->award($this->alice, RewardRule::current('infodot.answer.accepted'), 'ref-a', 'evt-a', approved: true, platform: 'infodot');
        $ledger->award($this->alice, RewardRule::current('infodot.answer.accepted'), 'ref-b', 'evt-b', approved: true, platform: 'infodot');

        $ledger->redeem($this->alice, 5, 'api:key_one');

        // `key_one` as a LIKE pattern would also match `keyXone`, and SQLite LIKE ignores case (`KEY_ONE`).
        $this->assertCount(0, LedgerEntry::keyPrefix('api:keyXone:')->get());
        $this->assertCount(0, LedgerEntry::keyPrefix('api:KEY_ONE:')->get());
        $this->assertCount(1, LedgerEntry::keyPrefix('api:key_one:')->get());
        $this->assertCount(1, $ledger->redeem($this->alice, 5, 'api:key_one'), 'a replay returns the same entries, nothing new');
        $this->assertSame(15, $ledger->balance($this->alice));
    }
}
