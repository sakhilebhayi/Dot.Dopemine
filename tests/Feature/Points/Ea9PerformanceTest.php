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
 * EA-9: the expiry jobs walk the ledger in chunks, and the actor lookups answer from an index.
 */
class Ea9PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private PointsLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RewardRuleSeeder::class);
        $this->ledger = app(PointsLedger::class);
    }

    private function awardMany(int $n): void
    {
        $rule = RewardRule::current('infodot.answer.published');
        for ($i = 1; $i <= $n; $i++) {
            $this->ledger->award((string) Str::uuid(), $rule, "infodot:answer:$i", "evt:chunk:$i", null, [], true);
        }
    }

    public function test_expiry_handles_more_lots_than_one_chunk_and_is_safe_to_repeat(): void
    {
        $this->awardMany(450);
        $this->travelTo(now()->addMonths(13));

        $this->assertSame(450, $this->ledger->expireDue(), 'every lot, across three chunks of 200');
        $this->assertSame(0, $this->ledger->expireDue(), 'a second run writes nothing');
        $this->assertSame(450, LedgerEntry::where('type', LedgerEntry::EXPIRE)->count());
    }

    public function test_marking_lots_warned_while_walking_them_neither_skips_nor_repeats_one(): void
    {
        $this->awardMany(450);
        $this->travelTo(now()->addMonths(11)->addDays(5));

        $seen = [];
        foreach ($this->ledger->dueForExpiryWarning() as $lot) {
            $seen[] = $lot->id;
            $this->ledger->markWarned($lot);
        }

        $this->assertCount(450, $seen);
        $this->assertCount(450, array_unique($seen));
        $this->assertCount(0, $this->ledger->dueForExpiryWarning());
    }

    public function test_the_actor_lookup_uses_its_index_on_sqlite(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('The plan format checked here is SQLite\'s; the migration also builds the PostgreSQL indexes.');
        }

        $plan = collect(DB::select('EXPLAIN QUERY PLAN '.LedgerEntry::where('meta->accepted_by', 'someone')->where('created_at', '>=', now()->startOfDay())->toRawSql()))
            ->map(fn ($row) => $row->detail)->implode(' | ');

        $this->assertStringContainsString('ledger_entries_meta_accepted_by_index', $plan);
    }
}
