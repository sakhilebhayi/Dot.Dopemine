<?php

/*
 * Six processes use the points service at the same moment, on purpose for the same person, reward, approver or contribution. Nobody may be answered
 * with an error, nothing may be paid twice, no cap or stock may be passed, and every chain of the ledger must still be whole. It commits rows: never
 * for a real database.
 */

use App\Exceptions\Points\InsufficientPoints;
use App\Models\LedgerEntry;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\RewardRule;
use App\Services\Points\ContributionEventProcessor;
use App\Services\Points\LedgerReconciler;
use App\Services\Points\PointsLedger;
use App\Services\Points\RewardRedemptions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

const HANDS = 6;
const GAP = 0.12;

if (($argv[1] ?? '') === 'work') {
    $said = ['answers' => [], 'errors' => []];
    foreach (json_decode((string) stream_get_contents(STDIN), true) as $job) {
        usleep((int) max(0, ($job['at'] - microtime(true)) * 1e6));
        try {
            $said['answers'][$job['part']][] = match ($job['do']) {
                'award' => app(PointsLedger::class)->award($job['who'], RewardRule::current($job['rule']), $job['ref'], $job['key'], null, $job['meta'] ?? [], true, 'infodot')->status,
                'redeem' => app(RewardRedemptions::class)->redeem($job['who'], Reward::findOrFail($job['reward']), $job['key']) ? 'redeemed' : '',
                'spend' => count(app(PointsLedger::class)->redeem($job['who'], $job['points'], $job['key'])) > 0 ? 'spent' : '',
                'event' => app(ContributionEventProcessor::class)->handle('infodot', $job['event'])['outcome'],
            };
        } catch (Throwable $e) {
            if ($e instanceof InsufficientPoints || str_starts_with($e::class, 'App\\Exceptions\\Points\\Reward')) {
                $said['answers'][$job['part']][] = class_basename($e);
            } else {
                $said['errors'][] = $job['part'].': '.preg_replace(['/\d+/', '/\(Connection.*/s'], ['N', ''], mb_substr($e->getMessage(), 0, 200));
            }
        }
    }
    echo "\nDID".json_encode($said);
    exit(0);
}

$rule = fn (string $name, array $more = []) => RewardRule::create(array_merge(['key' => "race.$name.".Str::random(8), 'version' => 1, 'platform' => 'infodot', 'event_type' => 'race', 'points' => 10, 'active' => true, 'effective_from' => now()->subMinute()], $more))->key;
$reward = fn (array $more) => Reward::create(array_merge(['key' => 'race.'.Str::random(12), 'title' => 'Race', 'kind' => 'capacity', 'price_points' => 10, 'active' => true], $more))->id;
$uuid = fn (): string => (string) Str::uuid();
$ledger = app(PointsLedger::class);
$plain = $rule('plain');
$capped = $rule('capped', ['daily_cap_points' => 30]);
$rich = function (int $lots = 1) use ($ledger, $plain, $uuid): string {
    $who = $uuid();
    for ($i = 0; $i < $lots; $i++) {
        $ledger->award($who, RewardRule::current($plain), 'start:'.$uuid(), $uuid());
    }

    return $who;
};

$jobs = array_fill(0, HANDS, []);
$checks = [];
$slot = 0;
$together = function (string $part, callable $make) use (&$jobs, &$slot): void {
    for ($h = 0; $h < HANDS; $h++) {
        $jobs[$h][] = ['part' => $part, 'at' => $slot * GAP + $h * 0.0005 * ($slot % 4)] + $make($h);
    }
    $slot++;
};

// One person earns and spends in six places at once.
$one = $rich(5);
for ($n = 0; $n < 30; $n++) {
    $together('one person', fn (int $h) => $h % 3 === 2
        ? ['do' => 'spend', 'who' => $one, 'points' => 3, 'key' => $uuid()]
        : ['do' => 'award', 'who' => $one, 'rule' => $plain, 'ref' => $uuid(), 'key' => $uuid()]);
}
$checks['one person: every earning and spending counts'] = fn (): array => [$ledger->balance($one), 50 + 30 * 4 * 10 - 30 * 2 * 3];

// A daily cap of 30 points, at 10 each.
$daily = array_map($uuid, range(1, 15));
foreach ($daily as $who) {
    $together('daily cap', fn (int $h) => ['do' => 'award', 'who' => $who, 'rule' => $capped, 'ref' => $uuid(), 'key' => $uuid()]);
}
$checks['daily cap: points above 30 a person'] = fn (): array => [collect($daily)->sum(fn ($who) => abs(30 - $ledger->balance($who))), 0];

// Rewards with three to give this month, and rewards with three in stock. Six different people ask at once.
foreach (['monthly_cap' => 'monthly limit', 'stock' => 'stock'] as $column => $part) {
    $rewards = [];
    for ($n = 0; $n < 15; $n++) {
        $rewards[] = $id = $reward([$column => 3]);
        $people = array_map($rich, array_fill(0, HANDS, 1));
        $together($part, fn (int $h) => ['do' => 'redeem', 'who' => $people[$h], 'reward' => $id, 'key' => $uuid()]);
    }
    $checks["$part: rewards not given exactly three times"] = fn (): array => [collect($rewards)->filter(fn ($id) => Redemption::where('reward_id', $id)->count() !== 3)->count(), 0];
}

// One approver may cause ten awards a day, whoever they go to.
$approvers = array_map($uuid, range(1, 8));
foreach ($approvers as $approver) {
    for ($n = 0; $n < 3; $n++) {
        $together('approver limit', fn (int $h) => ['do' => 'award', 'who' => $uuid(), 'rule' => $plain, 'ref' => $uuid(), 'key' => $uuid(), 'meta' => ['accepted_by' => $approver]]);
    }
}
$checks['approver limit: approvers without exactly ten awards'] = fn (): array => [collect($approvers)->filter(fn ($a) => LedgerEntry::where('meta->accepted_by', $a)->count() !== 10)->count(), 0];

// Two people reward each other at the same moment.
for ($n = 0; $n < 15; $n++) {
    [$a, $b] = [$uuid(), $uuid()];
    $together('each other', fn (int $h) => ['do' => 'award', 'who' => $h % 2 ? $a : $b, 'rule' => $plain, 'ref' => $uuid(), 'key' => $uuid(), 'meta' => ['accepted_by' => $h % 2 ? $b : $a]]);
}

// The same answer is published and accepted by six messages at once, and one redemption is sent six times.
$refs = [];
for ($n = 0; $n < 15; $n++) {
    $refs[] = $ref = 'answer:'.$uuid();
    $event = ['event_id' => $uuid(), 'type' => 'infodot.answer.published', 'occurred_at' => now()->toIso8601String(), 'user_uuid' => $uuid(), 'contribution_ref' => $ref, 'visibility' => 'public', 'facts' => ['question_ref' => 'question:'.$n, 'approved' => true], 'actor_uuid' => $uuid()];
    $together('same message', fn (int $h) => ['do' => 'event', 'event' => $event]);
    $event = ['type' => 'infodot.answer.accepted', 'actor_uuid' => $uuid(), 'facts' => ['question_ref' => 'question:'.$n]] + $event;
    $together('accepted', fn (int $h) => ['do' => 'event', 'event' => ['event_id' => $uuid()] + $event]);
}
$checks['same message: answers not paid exactly once for being accepted'] = fn (): array => [collect($refs)->filter(fn ($r) => LedgerEntry::where('contribution_ref', $r)->where('rule_key', 'infodot.answer.accepted')->count() !== 1)->count(), 0];
$checks['same message: answers paid more than once for being published'] = fn (): array => [collect($refs)->filter(fn ($r) => LedgerEntry::where('contribution_ref', $r)->where('rule_key', 'infodot.answer.published')->count() > 1)->count(), 0];
$keys = [];
$open = $reward([]);
for ($n = 0; $n < 10; $n++) {
    [$who, $keys[]] = [$rich(3), $key = $uuid()];
    $together('same redemption', fn (int $h) => ['do' => 'redeem', 'who' => $who, 'reward' => $open, 'key' => $key]);
}
$checks['same redemption: charged other than once'] = fn (): array => [collect($keys)->filter(fn ($k) => (int) LedgerEntry::keyPrefix("redemption:$k:")->sum('points') !== -10)->count(), 0];

$start = microtime(true) + 1.5;
$all = [];
foreach ($jobs as $list) {
    $process = new Process([PHP_BINARY, __FILE__, 'work'], input: json_encode(array_map(fn (array $job) => ['at' => $start + $job['at']] + $job, $list)), timeout: 150);
    $process->start();
    $all[] = $process;
}
$answers = $errors = [];
foreach ($all as $process) {
    $process->wait();
    $said = json_decode((string) last(explode("\nDID", $process->getOutput())), true) ?? ['answers' => [], 'errors' => ['died: '.mb_substr($process->getOutput().$process->getErrorOutput(), 0, 300)]];
    foreach ($said['answers'] as $part => $list) {
        $answers[$part] = array_merge($answers[$part] ?? [], $list);
    }
    $errors = array_merge($errors, $said['errors']);
}

$bad = 0;
echo HANDS.' at once, '.$slot.' moments, '.round(microtime(true) - $start, 1)." s\n";
foreach ($answers as $part => $list) {
    echo "     $part: ".json_encode(array_count_values($list))."\n";
}
foreach ($checks as $what => $check) {
    [$is, $should] = $check();
    $bad += $is === $should ? 0 : 1;
    echo $is === $should ? 'ok   ' : 'FAIL ', "$what: $is", $is === $should ? '' : " (should be $should)", "\n";
}
$whole = app(LedgerReconciler::class)->run();
$bad += $whole['ok'] ? 0 : 1;
echo $whole['ok'] ? "ok   the ledger is whole: {$whole['entries']} entries\n" : 'FAIL the ledger: '.json_encode(array_map(fn ($p) => count($p), $whole['problems']))."\n";
echo $errors === [] ? "ok   nobody was answered with an error\n" : 'FAIL errors: '.count($errors)."\n";
foreach (array_slice(array_count_values($errors), 0, 10) as $error => $times) {
    echo "       {$times} x {$error}\n";
}
exit($bad === 0 && $errors === [] ? 0 : 1);
