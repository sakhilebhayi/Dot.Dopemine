<?php

namespace App\Services\Points;

use App\Models\LedgerEntry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Proves the ledger is still what the application wrote (EA-2, S-06). Read-only: it never changes anything, it reports.
 *
 * Checks, each a named list of problems in the result:
 *  - chain:        every person's entries chain from '' through `prev_hash` / `hash` (LedgerChain), and the person's
 *                  `ledger_accounts.head_hash` is the newest hash: an edit, removal or reorder outside the app shows here;
 *  - signs:        awards and refunds are positive; redeem, expire and reverse are zero or negative;
 *  - lots:         every redeem, expire and reverse draws on a lot (award or refund) of the same person;
 *  - overdrawn:    no lot has gone below zero;
 *  - once_per_lot: a lot was expired at most once and reversed at most once;
 *  - double_award: no contribution holds more live (unreversed) awards under one rule than the rule allows.
 *
 * Problems name entry and lot ids only, never a person's uuid: the deploy prints them into a public Actions log.
 *
 * The last result is kept in the cache for Guardian health (LedgerCheck).
 */
class LedgerReconciler
{
    public const CACHE_KEY = 'points:reconcile:last';

    /** @return array{ok: bool, checked_at: string, entries: int, accounts: int, problems: array<string, list<string>>} */
    public function run(): array
    {
        $problems = [
            'chain' => $this->chain(),
            'signs' => $this->ids("(type IN ('award','refund') AND points <= 0) OR (type IN ('redeem','expire','reverse') AND points > 0)"),
            'lots' => $this->orphans(),
            'overdrawn' => $this->overdrawn(),
            'once_per_lot' => $this->repeatedPerLot(),
            'double_award' => $this->doubleAwards(),
        ];
        $problems = array_filter($problems);

        $result = [
            'ok' => $problems === [],
            'checked_at' => now()->toIso8601String(),
            'entries' => DB::table('ledger_entries')->count(),
            'accounts' => DB::table('ledger_accounts')->count(),
            'problems' => $problems,
        ];

        Cache::put(self::CACHE_KEY, $result, now()->addDays(7));

        return $result;
    }

    /** @return list<string> */
    private function chain(): array
    {
        $problems = [];
        $heads = [];
        $lastIds = [];

        DB::table('ledger_entries')->orderBy('id')->chunk(1000, function ($rows) use (&$problems, &$heads, &$lastIds): void {
            foreach ($rows as $row) {
                $previous = $heads[$row->user_uuid] ?? '';
                if ((string) $row->prev_hash !== $previous || ! hash_equals(LedgerChain::hash($previous, (array) $row), (string) $row->hash)) {
                    $problems[] = "entry {$row->id} breaks its chain";
                }
                $heads[$row->user_uuid] = (string) $row->hash;
                $lastIds[$row->user_uuid] = $row->id;
            }
        });

        $accounts = DB::table('ledger_accounts')->pluck('head_hash', 'user_uuid')->all();
        foreach ($heads as $uuid => $hash) {
            if (($accounts[$uuid] ?? null) !== $hash) {
                $problems[] = "the account whose newest entry is {$lastIds[$uuid]} has a different head (an entry was removed or added outside the app)";
            }
        }

        return $problems;
    }

    /** @return list<string> */
    private function ids(string $where): array
    {
        return DB::table('ledger_entries')->whereRaw($where)->orderBy('id')->limit(100)->pluck('id')->map(fn ($id) => "entry {$id}")->all();
    }

    /** @return list<string> */
    private function orphans(): array
    {
        return DB::table('ledger_entries as e')
            ->leftJoin('ledger_entries as lot', 'lot.id', '=', 'e.lot_id')
            ->whereIn('e.type', [LedgerEntry::REDEEM, LedgerEntry::EXPIRE, LedgerEntry::REVERSE])
            ->where(fn ($q) => $q->whereNull('lot.id')->orWhereNotIn('lot.type', LedgerEntry::LOT_TYPES)->orWhereColumn('lot.user_uuid', '!=', 'e.user_uuid'))
            ->orderBy('e.id')->limit(100)->pluck('e.id')->map(fn ($id) => "entry {$id} does not draw on a lot of the same person")->all();
    }

    /** @return list<string> */
    private function overdrawn(): array
    {
        return DB::table('ledger_entries as lot')
            ->whereIn('lot.type', LedgerEntry::LOT_TYPES)
            ->whereRaw('lot.points + COALESCE((select sum(d.points) from ledger_entries d where d.lot_id = lot.id), 0) < 0')
            ->orderBy('lot.id')->limit(100)->pluck('lot.id')->map(fn ($id) => "lot {$id} is below zero")->all();
    }

    /** @return list<string> */
    private function repeatedPerLot(): array
    {
        return DB::table('ledger_entries')->whereIn('type', [LedgerEntry::EXPIRE, LedgerEntry::REVERSE])->whereNotNull('lot_id')
            ->groupBy('lot_id', 'type')->havingRaw('count(*) > 1')->select('lot_id', 'type')->limit(100)->get()
            ->map(fn ($row) => "lot {$row->lot_id} has more than one {$row->type}")->all();
    }

    /** @return list<string> */
    private function doubleAwards(): array
    {
        $limits = DB::table('reward_rules')->select('key', DB::raw('max(max_awards_per_contribution) as allowed'))->groupBy('key')->pluck('allowed', 'key');

        return DB::table('ledger_entries as a')
            ->where('a.type', LedgerEntry::AWARD)->whereNotNull('a.contribution_ref')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ledger_entries as r')->whereColumn('r.lot_id', 'a.id')->where('r.type', LedgerEntry::REVERSE))
            ->groupBy('a.platform', 'a.rule_key', 'a.contribution_ref')
            ->select('a.platform', 'a.rule_key', 'a.contribution_ref', DB::raw('count(*) as live'))
            ->get()
            ->filter(fn ($row) => $row->live > (int) ($limits[$row->rule_key] ?? 1))
            ->take(100)
            ->map(fn ($row) => "{$row->platform}/{$row->contribution_ref} has {$row->live} live awards under {$row->rule_key}")
            ->values()->all();
    }
}
