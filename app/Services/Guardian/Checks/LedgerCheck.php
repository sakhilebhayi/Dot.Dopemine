<?php

namespace App\Services\Guardian\Checks;

use App\Services\Guardian\CheckResult;
use App\Services\Guardian\Contracts\GuardianCheck;
use App\Services\Points\LedgerReconciler;
use Illuminate\Support\Facades\Cache;

/**
 * The points ledger's integrity (LedgerReconciler). Uses the last reconciliation when it is under an hour old and
 * runs a fresh one otherwise, so a Guardian poll never reconciles more than once an hour. Only counts per check are
 * reported, never uuids.
 */
class LedgerCheck implements GuardianCheck
{
    public function key(): string
    {
        return 'points_ledger';
    }

    public function run(): CheckResult
    {
        $last = Cache::get(LedgerReconciler::CACHE_KEY);

        if (! is_array($last) || now()->diffInMinutes($last['checked_at'] ?? now()->subYear(), true) >= 60) {
            $last = app(LedgerReconciler::class)->run();
        }

        $metrics = ['entries' => $last['entries'], 'accounts' => $last['accounts'], 'checked_at' => $last['checked_at']]
            + collect($last['problems'])->map(fn (array $list) => count($list))->mapWithKeys(fn ($count, $check) => ["problems_{$check}" => $count])->all();

        return $last['ok']
            ? CheckResult::healthy('Ledger reconciled.', $metrics)
            : CheckResult::critical('The points ledger failed reconciliation.', $metrics);
    }
}
