<?php

namespace App\Console\Commands;

use App\Models\LedgerEntry;
use App\Models\RewardRule;
use App\Services\Points\PointsLedger;
use Database\Seeders\RewardRuleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * EA-9 (P-04): how long the three hot paths take as the ledger grows: an award (the intake), a person's balance and history (the
 * summary) and a redemption. It writes real rows, so it refuses to run anywhere but a local or testing database. Run it against a
 * scratch SQLite file with the production driver settings:
 *
 *   DB_CONNECTION=sqlite DB_DATABASE=/tmp/dopemine-load.sqlite APP_ENV=local php artisan migrate --force
 *   DB_CONNECTION=sqlite DB_DATABASE=/tmp/dopemine-load.sqlite APP_ENV=local php artisan points:load-test --users=200 --awards=3000
 */
class PointsLoadTest extends Command
{
    protected $signature = 'points:load-test {--users=200 : people who receive points} {--awards=3000 : awards to write} {--reads=300 : summary reads to time} {--redeems=100 : redemptions to time}';

    protected $description = 'Time award, summary and redemption on a scratch database (local or testing only).';

    public function handle(PointsLedger $ledger): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('This writes real rows. It only runs when APP_ENV is local or testing, on a scratch database.');

            return self::FAILURE;
        }

        $this->callSilent('db:seed', ['--class' => RewardRuleSeeder::class, '--force' => true]);
        $rule = RewardRule::current('infodot.answer.published');
        $awards = (int) $this->option('awards');
        // The daily cap allows a person only a few awards a day, so enough people are made for every award to be written.
        $people = array_map(fn () => (string) Str::uuid(), range(1, max(1, (int) $this->option('users'), (int) ceil($awards / 4))));

        // Actors are people, so they are UUIDs like everywhere else in the ledger.
        $actors = [];
        $intake = [];
        $written = 0;
        $outcomes = [];
        for ($i = 1; $i <= $awards; $i++) {
            $started = hrtime(true);
            $outcome = $ledger->award($people[$i % count($people)], $rule, "load:answer:$i", "evt:load:$i", null, ($i % 2 === 0 ? ['accepted_by' => $actors[intdiv($i, 20)] ??= (string) Str::uuid()] : []), true);
            $intake[] = (hrtime(true) - $started) / 1e6;
            $written += $outcome->awarded() ? 1 : 0;
            $outcomes[$outcome->status] = ($outcomes[$outcome->status] ?? 0) + 1;
        }

        $summary = [];
        for ($i = 0; $i < (int) $this->option('reads'); $i++) {
            $who = $people[array_rand($people)];
            $started = hrtime(true);
            $ledger->balance($who);
            $ledger->history($who, 50);
            $ledger->openLots($who);
            $summary[] = (hrtime(true) - $started) / 1e6;
        }

        $redeem = [];
        for ($i = 0; $i < (int) $this->option('redeems'); $i++) {
            $who = $people[$i % count($people)];
            if ($ledger->balance($who) < 1) {
                continue;
            }
            $started = hrtime(true);
            try {
                $ledger->redeem($who, 1, "load:redeem:$i", 'load test');
            } catch (\Throwable) {
                continue;
            }
            $redeem[] = (hrtime(true) - $started) / 1e6;
        }

        $expireStart = hrtime(true);
        $this->table(['Path', 'Samples', 'p50 ms', 'p95 ms', 'max ms'], [
            $this->row('award (intake)', $intake),
            $this->row('balance + history + open lots (summary)', $summary),
            $this->row('redeem', $redeem),
        ]);
        $this->line($written.' of '.$awards.' awards were written (outcomes: '.json_encode($outcomes).'). Ledger rows now: '.LedgerEntry::count().'. Expiry scan of an empty window: '.round((hrtime(true) - $expireStart) / 1e6, 1).' ms (measured after the table above).');

        return self::SUCCESS;
    }

    /**
     * @param  list<float>  $ms
     * @return list<float|int|string>
     */
    private function row(string $name, array $ms): array
    {
        if ($ms === []) {
            return [$name, 0, '-', '-', '-'];
        }
        sort($ms);
        $at = fn (float $p) => $ms[(int) min(count($ms) - 1, floor($p * count($ms)))];

        return [$name, count($ms), round($at(0.5), 2), round($at(0.95), 2), round(end($ms), 2)];
    }
}
