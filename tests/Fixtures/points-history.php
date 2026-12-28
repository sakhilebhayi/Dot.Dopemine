<?php

/*
 * For the MariaDB rehearsal: a year of points for a few made-up people, written by the ledger itself, so that the chain of hashes that goes over to
 * MariaDB is a real one. It has letters outside latin1, and entries in the hour British summer time skips and the hour it repeats. Never for a real
 * database.
 */

use App\Models\LedgerEntry;
use App\Models\Reward;
use App\Models\RewardRule;
use App\Services\Points\LedgerReconciler;
use App\Services\Points\PointsLedger;
use App\Services\Points\RewardRedemptions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$ledger = app(PointsLedger::class);
$rule = RewardRule::current('infodot.answer.published') ?? exit("no rule\n");
$people = array_map(fn () => (string) Str::uuid(), range(1, 5));
$reward = Reward::create(['key' => 'rehearsal', 'title' => 'Zoë 名前 😀', 'kind' => 'capacity', 'price_points' => 3, 'active' => true]);
$given = 0;

foreach (['2025-11-03 09:00:00', '2026-03-29 00:59:59', '2026-03-29 01:30:00', '2026-06-30 23:59:59', '2026-10-25 00:30:00', '2026-10-25 01:30:00', '2026-12-20 12:00:00'] as $day => $moment) {
    Carbon::setTestNow(Carbon::parse($moment, 'UTC'));
    foreach ($people as $i => $who) {
        $meta = ['event' => 'rehearsal', 'accepted_by' => $people[($i + 1) % 5], 'note' => "It's \"Zoë\" \\ 名前 😀 / ünïcode", 'b' => 1, 'a' => 1.5, 'none' => null];
        $given += $ledger->award($who, $rule, "rehearsal:$day:$i", "rehearsal:award:$day:$i", null, $meta, true, 'infodot')->awarded() ? 1 : 0;
    }
}
$redemption = app(RewardRedemptions::class)->redeem($people[0], $reward, 'rehearsal-1');
app(RewardRedemptions::class)->fail($redemption, 'Zoë 😀 could not be reached');
app(RewardRedemptions::class)->redeem($people[1], $reward, 'rehearsal-2');
$ledger->reverse(LedgerEntry::where('user_uuid', $people[2])->where('type', 'award')->latest('id')->firstOrFail(), 'Duplicate: ünïcode 😀', 'rehearsal:reverse');
$expired = $ledger->expireDue();
Carbon::setTestNow();

$result = app(LedgerReconciler::class)->run();
echo "{$given} awards, {$expired} expired, {$result['entries']} entries, ", $result['ok'] ? 'THE LEDGER IS WHOLE' : json_encode($result['problems']), "\n";
exit($result['ok'] && $given >= 30 && $expired > 0 ? 0 : 1);
