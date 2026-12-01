<?php

namespace Tests\Feature\Points;

use App\Models\RewardRule;
use App\Models\User;
use App\Services\Points\AbuseSignals;
use App\Services\Points\AwardOutcome;
use App\Services\Points\PointsLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** EA-3 (G-01, G-02): daily caps on accepted and verified answers, per-approver limits, and the abuse signals. */
class ActorLimitsTest extends TestCase
{
    use RefreshDatabase;

    private PointsLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(PointsLedger::class);
    }

    private function accept(string $author, string $actor, string $ref): AwardOutcome
    {
        return $this->ledger->award($author, RewardRule::current('infodot.answer.accepted'), $ref, 'evt-'.$ref, null, ['accepted_by' => $actor], true, 'infodot');
    }

    public function test_accepted_and_verified_answers_now_have_a_daily_cap_as_a_new_rule_version(): void
    {
        foreach (['infodot.answer.accepted', 'infodot.solution.verified'] as $key) {
            $rule = RewardRule::current($key);
            $this->assertSame(30, $rule->daily_cap_points);
            $this->assertSame(2, $rule->version, 'published as a new version, version 1 untouched');
            $this->assertNull(RewardRule::where('key', $key)->where('version', 1)->value('daily_cap_points'));
        }
    }

    public function test_one_approver_can_pay_one_author_at_most_three_times_a_day(): void
    {
        config(['points.actor_limits.max_awards_per_author_per_day' => 3]);
        RewardRule::revise('infodot.answer.accepted', ['daily_cap_points' => null]);
        [$farmer, $sock] = [(string) Str::uuid(), (string) Str::uuid()];

        foreach (range(1, 3) as $i) {
            $this->assertSame(AwardOutcome::AWARDED, $this->accept($farmer, $sock, "a-{$i}")->status);
        }
        $this->assertSame(AwardOutcome::ACTOR_LIMITED, $this->accept($farmer, $sock, 'a-4')->status);
        $this->assertSame(30, $this->ledger->balance($farmer));

        $this->travel(1)->days();
        $this->assertSame(AwardOutcome::AWARDED, $this->accept($farmer, $sock, 'a-5')->status, 'one-way help across days is still paid in full');
        $this->assertSame(40, $this->ledger->balance($farmer));
    }

    public function test_one_approver_can_cause_at_most_ten_awards_a_day_across_everyone(): void
    {
        config(['points.actor_limits.max_awards_per_day' => 10]);
        $sock = (string) Str::uuid();

        foreach (range(1, 10) as $i) {
            $this->assertSame(AwardOutcome::AWARDED, $this->accept((string) Str::uuid(), $sock, "b-{$i}")->status);
        }
        $this->assertSame(AwardOutcome::ACTOR_LIMITED, $this->accept((string) Str::uuid(), $sock, 'b-11')->status);
    }

    public function test_back_office_approvals_and_a_switched_off_limit_are_not_counted(): void
    {
        config(['points.actor_limits.max_awards_per_author_per_day' => 1]);
        RewardRule::revise('infodot.answer.accepted', ['daily_cap_points' => null]);
        $author = (string) Str::uuid();

        $this->assertSame(AwardOutcome::AWARDED, $this->accept($author, 'admin:1', 'c-1')->status);
        $this->assertSame(AwardOutcome::AWARDED, $this->accept($author, 'admin:1', 'c-2')->status);

        config(['points.actor_limits.enabled' => false]);
        $actor = (string) Str::uuid();
        $this->assertSame(AwardOutcome::AWARDED, $this->accept($author, $actor, 'c-3')->status);
        $this->assertSame(AwardOutcome::AWARDED, $this->accept($author, $actor, 'c-4')->status);
    }

    public function test_the_daily_cap_on_accepted_answers_stops_the_fourth_one(): void
    {
        config(['points.actor_limits.enabled' => false]);
        $author = (string) Str::uuid();

        foreach (range(1, 3) as $i) {
            $this->assertSame(AwardOutcome::AWARDED, $this->accept($author, (string) Str::uuid(), "d-{$i}")->status);
        }
        $this->assertSame(AwardOutcome::DAILY_CAP, $this->accept($author, (string) Str::uuid(), 'd-4')->status);
    }

    public function test_abuse_signals_find_one_way_pairs_and_rings(): void
    {
        config(['points.actor_limits.enabled' => false]);
        RewardRule::revise('infodot.answer.accepted', ['daily_cap_points' => null]);
        [$a, $b, $c, $farmer, $sock] = array_map(fn () => (string) Str::uuid(), range(1, 5));

        $this->accept($b, $a, 'r-1');
        $this->accept($c, $b, 'r-2');
        $this->accept($a, $c, 'r-3');
        foreach (range(1, 3) as $i) {
            $this->accept($farmer, $sock, "s-{$i}");
        }

        $signals = app(AbuseSignals::class);
        $this->assertCount(1, $signals->rings());
        $this->assertEqualsCanonicalizing([$a, $b, $c], $signals->rings()->first());
        $this->assertSame([$sock, $farmer, 3], [$signals->oneWayPairs()->first()['actor'], $signals->oneWayPairs()->first()['author'], $signals->oneWayPairs()->first()['awards']]);
        $this->assertSame($farmer, $signals->topEarners()->first()->user_uuid);
    }

    public function test_the_abuse_page_is_for_administrators_only(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('admin.points.abuse'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.points.abuse'))->assertOk()->assertSee('Abuse signals')->assertSee('Rings of three');
    }
}
