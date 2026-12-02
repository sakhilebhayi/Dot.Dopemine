<?php

namespace App\Services\Points;

use App\Models\LedgerEntry;
use App\Models\RewardEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Patterns that farming leaves in the ledger (EA-3, G-02), over the last WINDOW_DAYS days. Read-only and advisory: an
 * administrator decides, and reverses through the platform if it is abuse.
 *
 *  - top earners and the people who caused the most awards (who accepted, verified or approved);
 *  - one-way pairs: one account repeatedly paying the same author (the shape a second account leaves);
 *  - rings: three accounts that each paid the next (A -> B -> C -> A), which pair decay cannot see;
 *  - how often the safeguards refused an award (caps, pair decay, actor limits).
 */
class AbuseSignals
{
    public const WINDOW_DAYS = 30;

    private const LIMIT = 20;

    /**
     * One row per person: `user_uuid`, `points` (their award total) and `awards` (how many), straight from the query.
     *
     * @return Collection<int, \stdClass>
     */
    public function topEarners(): Collection
    {
        return LedgerEntry::query()->where('type', LedgerEntry::AWARD)->where('created_at', '>=', $this->since())
            ->groupBy('user_uuid')->selectRaw('user_uuid, sum(points) as points, count(*) as awards')
            ->orderByDesc('points')->limit(self::LIMIT)->toBase()->get();
    }

    /** @return Collection<int, array{actor: string, awards: int, points: int, authors: int}> */
    public function topActors(): Collection
    {
        return $this->edges()->groupBy('actor')
            ->map(fn (Collection $rows, string $actor) => ['actor' => $actor, 'awards' => $rows->sum(fn (array $e) => $e['awards']), 'points' => $rows->sum(fn (array $e) => $e['points']), 'authors' => $rows->count()])
            ->sortByDesc('awards')->take(self::LIMIT)->values();
    }

    /** @return Collection<int, array{actor: string, author: string, awards: int<3, max>, points: int}> */
    public function oneWayPairs(): Collection
    {
        $edges = $this->edges();
        $reverse = $edges->mapWithKeys(fn (array $e) => [$e['author'].'>'.$e['actor'] => true]);

        return $edges->filter(fn (array $e) => $e['awards'] >= 3 && ! isset($reverse[$e['actor'].'>'.$e['author']]))
            ->sortByDesc('awards')->take(self::LIMIT)->values();
    }

    /** @return Collection<int, array{string, string, string}> each ring as [A, B, C] where A paid B, B paid C and C paid A */
    public function rings(): Collection
    {
        $paid = [];
        foreach ($this->edges() as $edge) {
            $paid[$edge['actor']][$edge['author']] = true;
        }

        $rings = [];
        foreach ($paid as $a => $targets) {
            foreach (array_keys($targets) as $b) {
                foreach (array_keys($paid[$b] ?? []) as $c) {
                    if ($c !== $a && $c !== $b && isset($paid[$c][$a])) {
                        $ring = [$a, $b, $c];
                        sort($ring);
                        $rings[implode('|', $ring)] = [$a, $b, $c];
                    }
                }
            }
        }

        return collect(array_values($rings))->take(self::LIMIT);
    }

    /** @return array<string, int> refused outcomes in the window, by reason */
    public function refusals(): array
    {
        return RewardEvent::query()->where('received_at', '>=', $this->since())
            ->whereIn('outcome', [AwardOutcome::DAILY_CAP, AwardOutcome::PAIR_LIMITED, AwardOutcome::ACTOR_LIMITED])
            ->groupBy('outcome')->pluck(DB::raw('count(*)'), 'outcome')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Who paid whom in the window: one row per (actor, author) with the number of awards and points. The actor is
     * whoever accepted, verified or approved; back-office approvals are left out.
     *
     * @return Collection<int, array{actor: string, author: string, awards: int, points: int}>
     */
    private function edges(): Collection
    {
        return LedgerEntry::query()->where('type', LedgerEntry::AWARD)->where('created_at', '>=', $this->since())->whereNotNull('meta')
            ->get(['user_uuid', 'points', 'meta'])
            ->map(fn (LedgerEntry $e) => ['actor' => $e->meta['accepted_by'] ?? $e->meta['verified_by'] ?? $e->meta['approved_by'] ?? null, 'author' => $e->user_uuid, 'points' => $e->points])
            ->filter(fn (array $e) => is_string($e['actor']) && $e['actor'] !== '' && ! str_starts_with($e['actor'], 'admin:'))
            ->groupBy(fn (array $e) => $e['actor'].'>'.$e['author'])
            ->map(fn (Collection $rows) => ['actor' => $rows->first()['actor'], 'author' => $rows->first()['author'], 'awards' => $rows->count(), 'points' => $rows->sum(fn (array $e) => $e['points'])])
            ->values();
    }

    private function since(): Carbon
    {
        return now()->subDays(self::WINDOW_DAYS);
    }
}
