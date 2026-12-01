<?php

namespace App\Console\Commands;

use App\Services\Points\LedgerReconciler;
use Illuminate\Console\Command;

/** Read-only integrity check of the Dot Points ledger (LedgerReconciler). Exit code 1 when anything is wrong. */
class ReconcilePointsLedger extends Command
{
    protected $signature = 'points:reconcile {--json : Print the result as JSON}';

    protected $description = 'Check the points ledger: hash chain, signs, lots, overdrafts, single expiry/reversal, double awards';

    public function handle(LedgerReconciler $reconciler): int
    {
        $result = $reconciler->run();

        if ($this->option('json')) {
            $this->line((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } elseif ($result['ok']) {
            $this->info("Ledger reconciled: {$result['entries']} entries, {$result['accounts']} accounts, no problems.");
        } else {
            $this->error('Ledger problems found:');
            foreach ($result['problems'] as $check => $list) {
                $this->line("  {$check}: ".count($list).' -- '.implode('; ', array_slice($list, 0, 5)));
            }
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
