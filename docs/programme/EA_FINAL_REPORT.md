# Enterprise readiness audit: final report (Dot.Dopemine)

**Brief:** `~/Dot/briefs/ENTERPRISE_READINESS_AUDIT.md` (owner, 2026-11-26). Baseline: `docs/programme/EA_ENTERPRISE_AUDIT.md` (EA-0, 2026-12-01).

This repository is public. Exploit detail is kept in the owner's private audit folder, and this report describes findings at the level of what was
wrong and what was done.

## 1. Executive summary

| | |
| --- | --- |
| Baseline (EA-0) | **5.4 / 10**, no Critical, 6 High |
| Independent re-score (EA-10, `494929f`) | **6.8 / 10**, scored by three reviewers who had not seen this report or any earlier audit note |
| After the re-score | The findings code can close are fixed and retested in the EA-10 PR. Not re-scored again |
| Target | 9.5 to 10. **Not reached**, and not claimed |

No Critical is open. The reviewers found the ledger core strong: signed requests that cover method, path, query, body and a first-use nonce; a
per-person lock taken before the balance is read; oldest-expiry-first spend; unique idempotency keys; database triggers that refuse updates and
deletes on all three drivers; a hash chain and six reconcile checks. The full suite passed and `points:reconcile` stayed clean after their probes.

They also found problems, the most important of which I introduced myself: the EA-9 index on `(type, expires_at)` made the hottest read worse on SQLite
(72 ms against 0.1 ms at 510,000 rows), because without table statistics the planner chose it for the per-person lots query. My EA-9 measurement
stopped at 20,000 rows and could not show it. It is removed in EA-10 and the migration now runs `ANALYZE`.

**Why the target is not reached.**

1. **Backups and expiry are paused by default (N-O2, N-O3).** `DOT_CRON_ESSENTIAL_ONLY` defaults to true, which skips the nightly backup and
   `points:expire` unless the host `.env` overrides it. Backups stay on the same disk, with no off-host copy and no tested restore of the ledger.
2. **Old request signatures are still accepted by default (N-S3).** `accept_v1` is true, and a v1 signature covers only the timestamp and body, so
   a captured read signature replays for five minutes. This is a migration-window setting that needs InfoDot to be sending v2 first.
3. **Tamper evidence is unkeyed (N-S4).** The hash chain and its head live in the same database, so someone with write access can rewrite the tail and
   reconcile will still pass. It detects accidents, not an attacker with the database.
4. **Performance on SQLite under bursts (N-P2, N-P3)** was the weakest area, 5.0. Intake lost most of a concurrent burst to lock errors, and the nightly
   expiry scan grew with the whole history. Both are addressed in EA-10; neither has been re-measured on the host.

## 2. Phases delivered

| Phase | PR | What it closed |
| --- | --- | --- |
| EA-0 audit and plan | #142 | Baseline 5.4, findings register, plan |
| EA-1 platform authentication | #143 | Request signature v2 with nonce and replay cache, per-capability keys |
| EA-2 ledger integrity | #144 | Locks, append-only triggers, hash chain, `points:reconcile` |
| EA-3 abuse controls | #145 | Daily caps, per-actor limits, pair decay |
| EA-4 deletion and POPIA | #146 | Evidence kept when a recorder is deleted, tombstones, pseudonymisation |
| EA-5 sign-in and honest endpoints | #147 | InfoDot OIDC client, retired token path, honest intervention answer |
| EA-6 operations and CI | #149 | No logs in public Actions, deploy pinned to the CI-green commit, PHPStan gate, restore runbook |
| CI reuse | #161 | Deploy reuses a green CI run |
| EA-7 shell UX and accessibility | #148 | Vite build, one navigation, state bar, enforced CSP |
| EA-8 email | #153 | Queued account mail with a scheduled worker, unaddressable back-off, mail health |
| EA-9 performance | #163 | Chunked expiry, actor expression indexes, load test, measured record |
| EA-10 independent re-score and fixes | this PR | Re-score by three fresh reviewers; their fixable findings closed |

## 3. Final scorecard

Scores are the independent reviewers' scores on `494929f`. The EA-10 fixes landed after scoring and are not credited.

| Area | Weight | Final | Reviewer | Evidence |
| --- | ---: | ---: | --- | --- |
| Security and data protection | 20% | **6.8** | Security and operations | Sound signing, locking and ledger guards; a redemption key collision, UUID letter case splitting accounts, v1 signatures still accepted, an unkeyed hash chain, a permissive CSP, a policy that overstates anonymity |
| Functional correctness | 15% | **7.0** | Functional | Arithmetic, caps, pair decay and idempotency behaved; a reversed contribution could be paid again on acceptance, a refund shortened newer lots, a reversal could be laundered through redeem and refund |
| UX/UI quality | 15% | **7.0** | UX and code | Coherent restrained shell and back-office; dark-only, two design languages, un-themed account pages, empty grid cells read as broken panels |
| Accessibility | 10% | **7.5** | UX and code | axe clean on every back-office page; contrast and link-underline failures on a few pages; the bell is not mounted |
| Email and notifications | 10% | **7.0** | Functional | Queued mail with retries and failure records; one warning email per lot, no mail-health view, no queue-age signal |
| Performance and scalability | 10% | **5.0** | Functional | Fast at small size; one index made the hot read slow at scale, intake lost a burst to lock errors, the expiry scan was quadratic in history |
| Code quality and architecture | 10% | **7.5** | UX and code | PHPStan zero, Pint clean, behavioural tests; 60 known advisories in the lock file, a stale README, a dead view |
| Infrastructure and operations | 10% | **6.0** | Security and operations | Pinned, confirmed, flock-guarded deploy; no backup before migrate, backups paused by default, a failed deploy leaves the site down |
| **Weighted total** | 100% | **6.8** | | 5.4 at baseline |

## 4. Findings from the re-score, and what happened

| ID | Sev | Finding | Status |
| --- | --- | --- | --- |
| N-P1 | High | My EA-9 `(type, expires_at)` index was chosen by SQLite for the per-person lots query and made every balance and summary read slower as the ledger grew | **Fixed**: the index is dropped and `ANALYZE` runs in the migration. The expiry job no longer needs it |
| N-P2, N-O4 | High | SQLite transactions began as a read and later wrote, so a burst of concurrent intake failed with "database is locked" (55% in the reviewer's harness) | **Fixed in configuration**: immediate transactions, a 5 s busy timeout, WAL. Not re-measured; the HTTP-level result was not verified |
| N-S1 | High | A redemption whose key started with another request's key plus a colon was mistaken for that request: no points deducted, a second redemption and stock claimed | **Fixed**: only the single-segment entries a request wrote count as its own. Tests added |
| N-C2 | High | `composer audit` reported 60 advisories across 12 packages, including the framework | **Fixed**: the vulnerable packages are updated inside the existing constraints (no `composer.json` change), and `composer audit --locked` now blocks the CI gate |
| N-O1 | High | No backup before `migrate --force`; a failed migrate left the app down with no copy | **Fixed**: a consistent ledger copy is taken with writes stopped, before any code or migration changes; a failed backup stops the deploy and brings the site back; a failed migrate is reported with the recovery step. Backup files now carry their time |
| N-S2 | Medium | The upper-case spelling of a UUID was a second account, doubling a daily cap and bypassing a closed-account tombstone | **Fixed**: ingestion lower-cases user, actor and tenant UUIDs. Test added |
| N-F1 | Medium | `answer.accepted` did not check a reversed or flagged contribution, so a re-sent acceptance paid again | **Fixed**: the same guard the other paths use. Test added |
| N-P3 | Medium | The nightly expiry scan re-read every lot that had ever lapsed (15 s for 210,000 settled lots) | **Fixed**: lots that already have an expiry row are excluded in the query. Test added |
| N-A1 | Medium | Dashboard zero-pad digits failed contrast (2.3:1) | **Fixed**: the token is 5.2:1 on every panel colour; assets rebuilt |
| N-S3 | Medium | v1 request signatures accepted by default | **Owner**: set `POINTS_SIGNATURE_ACCEPT_V1=false` once InfoDot sends v2 |
| N-O2, N-O3 | High/Med | Backup and expiry paused by default; same-disk backups, no restore tooling | **Owner**: cron scope, off-host copy, a restore drill |
| N-S4 | Medium | Unkeyed hash chain | **Owner/design**: a keyed or externally anchored head |
| N-F2, N-F3 | Medium | A refund after a failed multi-lot redemption shortens newer lots; a reversal can be laundered through redeem and refund | Open: needs a per-lot refund and a lineage link |
| N-F4, N-F5 | Low | Daily caps use the UTC day; `total_earned` counts reversed awards | Open: needs a business-day decision |
| N-E1 to N-E4 | Medium/Low | One warning email per lot; no mail-health view or queue-age signal; closed-registration invitation wording; a GET that writes | Open |
| N-U1 to N-U6, N-A2 to N-A5, N-C1 | Medium/Low | Empty grid cells, un-themed account pages, dark-only shell, 12 nav links on a phone, UUIDs only, missing h1, the bell not mounted | Open: design work through the design skills |
| N-S5 to N-S8, N-O5 to N-O7, N-C3 to N-C5 | Low | CSP `unsafe-inline`/`unsafe-eval`, policy wording, `points:reconcile` unscheduled, tag-pinned actions, stale README and a dead view | Open |

## 5. Regression check

The immediate-transaction setting changes when a transaction takes the write lock, so overlapping writers now queue instead of failing. It cannot
reorder ledger writes, which already took a per-person lock. The expiry query adds an anti-join on an indexed column. The key-family change makes a
match stricter, never looser. The updated packages pass the full suite (634 tests), PHPStan and Pint.

Two things were not verified: the concurrency fix has not been re-run against the reviewer's burst harness, and the index removal has not been
re-measured at 510,000 rows. Both should be repeated on a copy of the host database.

## 6. What the owner needs to do

1. Decide the cron scope so the nightly backup and `points:expire` run, copy backups off the host, and rehearse a ledger restore.
2. Set `POINTS_SIGNATURE_ACCEPT_V1=false` once InfoDot sends v2 signatures.
3. Register the InfoDot OIDC client so `/login` redirects to central sign-in (it still answers 200).
4. Confirm the host mailer (not `log`), and decide how many expiry-warning emails a person should get.
5. Decide a business day for the daily caps, and whether the policy wording about anonymity after closure should change.
6. Run a screen-reader pass and decide on a light theme for the signed-in shell.
