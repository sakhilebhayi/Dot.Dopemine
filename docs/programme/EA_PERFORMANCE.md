# Dot.Dopemine performance record (EA-9)

Findings P-02, P-03 and P-04 from the enterprise audit.

## What changed

| Finding | Change |
| --- | --- |
| P-02 | `expireDue()` and `dueForExpiryWarning()` walk the lots 200 at a time by id instead of loading every matching lot in one query. `dueForExpiryWarning()` now returns a lazy collection; its two callers iterate it and mark each lot warned as they go, which the id cursor tolerates. |
| P-03 | Expression indexes on `meta` for `accepted_by`, `verified_by` and `approved_by` (each with `created_at`), matching the expression the query builder writes on SQLite and PostgreSQL, plus `(type, expires_at)` for the expiry jobs. Indexes change no row, so the append-only guard and the hash chain are untouched. |
| P-04 | `php artisan points:load-test` times award, summary and redemption. It writes real rows, so it runs only when `APP_ENV` is `local` or `testing`. |

## Measured

Scratch database, one process, `points:load-test`. Times are per call.

| Driver | Ledger rows | Award p50 / p95 / max | Summary p50 / p95 | Redeem p50 / p95 |
| --- | ---: | --- | --- | --- |
| SQLite (production driver) | 3,300 | 1.12 / 1.72 / 14.9 ms | 0.68 / 0.73 ms | 1.07 / 1.19 ms |
| SQLite | 20,300 | 2.36 / 6.69 / 17.5 ms | 3.74 / 3.99 ms | 2.76 / 2.99 ms |
| PostgreSQL 16 | 3,200 | 1.93 / 2.74 / 5.6 ms | 0.68 / 0.72 ms | 1.22 / 1.28 ms |
| PostgreSQL 16 | 20,200 | 1.95 / 2.94 / 6.2 ms | 0.69 / 0.73 ms | 1.23 / 1.29 ms |

PostgreSQL stays flat as the ledger grows; SQLite grows slowly with the ledger (the summary read roughly doubles from 3k to 20k rows, because it reads
a person's lots and the `remaining` sum for each). Both are far inside any limit the platform meets today.

## What this does not show

- **The new `meta` indexes made no visible difference on SQLite up to 20,000 rows** (the same run with the three indexes dropped gave the same
  figures). The planner uses them (checked with `EXPLAIN QUERY PLAN` on SQLite and `EXPLAIN` on PostgreSQL), and the scan they replace is cheap at this
  size, so the benefit is for a ledger one or two orders of magnitude larger. There is no figure for that yet.
- Concurrent load: the command is one process. The concurrent-spend harness from EA-2 covers correctness under contention, not throughput.
- The production host: these are a laptop's numbers. Re-run on the host's SQLite file (a copy, never the live database) before relying on them.

## Note on the daily cap

The default daily cap allows a person only a few awards a day, so the load test makes enough people for every award to be written and reports the
outcome counts, so a capped run is visible rather than silently fast.
