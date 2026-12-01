# Enterprise readiness audit: Phase 1 baseline and remediation plan (Dot.Dopemine)

**EA-0, 2026-12-01.** Brief: `~/Dot/briefs/ENTERPRISE_READINESS_AUDIT.md` (13 phases, weighted scorecard, target 9.5–10
earned by evidence). Structure copied from InfoDot R-72 and the Dot.Files / Dot.Design runs; findings are this
repository's own.

Scope: the `main` branch (the repository's real default; verified with `git remote show origin`) at `398afda`, which is
also what production runs (last deploy run 2026-11-27, head `398afda`). This phase is read-only: no code, host,
`.env` or production data was changed. The only writes were a throwaway SQLite file and a test `.env` on this machine.

Dot.Dopemine has two halves:

- **The Dot Points ledger** (`app/Services/Points`, `/api/ingest/contributions`, `/api/points/*`, `/admin/points`).
  InfoDot reports community contributions, Dopemine decides what they are worth, keeps an append-only ledger, and
  lets people spend points on a price list. This is what the rest of the ecosystem depends on, so the brief's extra
  weighting (ledger integrity, abuse controls, platform authentication, POPIA, blast radius) applies here first.
- **The mechanic catalogue** (certified engagement mechanics, team deployments, wellbeing observations, the ethics
  gate, the Dot.Brain intervention endpoint).

The repository is **public**. Reproduction detail for the security findings is kept outside it, in the owner's private
session notes (`dot-dopemine-ea0-private-detail.md`). This file names each issue and its location, nothing more.

## 1. Measured baseline

| Measure | Value | Source |
| --- | --- | --- |
| Size | 109 PHP files in `app/` (6,723 lines); 3 Livewire components; 26 migrations; 64 test files | file counts |
| PHP tests | **453 tests: 445 pass, 8 skipped, 0 fail**, 2,334 assertions, 107 s on SQLite in memory | `php artisan test` |
| Static analysis | PHPStan now runs (the CI comment saying it cannot is out of date) and reports **75 errors**. It is informational only: not a CI gate | `phpstan analyse` |
| Style | Pint is a CI gate and passes on `main` | `ci.yml`, last CI run |
| Dependencies | `npm audit --omit=dev`: 0. `composer audit`: **not tested** locally (Packagist timed out twice). CI runs it as information only | audits |
| Ledger concurrency | Six processes spent one 10-point balance on a 10-point reward at the same moment, on a file SQLite database, three times. **Exactly one spend succeeded each time.** Safe on SQLite, but only because of lock ordering (S-04) | scratch race script |
| Live `/up`, `/up/scheduler` | 200; scheduler heartbeat 50 s old (stale after 180 s) | `curl` |
| Live sign-in | **`/login` answers 200 with a local password form. It does not 302 to `/sso/login`**: there is no OIDC client in this repository (F-01). `/register` 404 (registration closed). `/auth/ecosystem` GET 302 to `/login` | `curl` |
| Live exposure | `/dopemine/.env` and `storage/logs/laravel.log` 403. `/api/user`, `/api/points/rewards` and `/guardian/health` 401 without credentials. A bogus path gets a plain 404. **`/.well-known/security.txt` 404** | `curl` |
| Live headers | HSTS 180 days, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`. **CSP is report-only** and allows `'unsafe-inline' 'unsafe-eval'` and `cdn.tailwindcss.com` (UX-01) | `curl -I` |
| Live cookies | `dotdopemine-session`: secure, httponly, `samesite=lax`, 2 h. XSRF-TOKEN: secure, lax | `curl -I` |
| Scheduler | Cron is essential-only by owner order (`config/dot_cron.php`). The essential list is **not empty**: `points:warn-expiring`, plus `queue:work` and the heartbeat. Paused: nightly SQLite backup, `points:expire`, the decoupling scan | `config/dot_cron.php`, `EssentialCron.php` |
| Deploy | Manual `workflow_dispatch` with a typed confirmation. It deploys `origin/main` as it is at run time, not the SHA that CI tested | `deploy.yml` |
| Repository | **Public.** `server-logs.yml` prints 120 lines of the production Laravel log into the Actions log (never run so far) | `gh repo view`, `gh run list` |
| Consumer resilience | InfoDot's `PointsClient` uses 3 s connect / 5 s total timeouts, caches a person's summary for 60 s, catches connection failures, and its outbox retries 409/425/429/5xx. A Dopemine outage degrades InfoDot's points panel and delays awards; it does not take InfoDot down | `InfoDot/app/Services/Points/PointsClient.php` |

## 2. Initial scorecard (brief's weights)

| Area | Weight | Initial | Basis |
| --- | ---: | ---: | --- |
| Security and data protection | 20% | **5.0** | The ledger is carefully designed: points are derived, never stored; awards and spends are idempotent with unique keys; an author can never approve, accept or verify their own work; the seminar gate is re-checked inside the processor; admin access is checked before route-model binding; HMAC comparison is constant-time.<br>Points lost on:<br>• a request signature not bound to the method, path or query, with no replay cache (S-01, High);<br>• a public workflow that prints production logs (S-02, High);<br>• account deletion cascading into shared ethics evidence (D-01, High);<br>• one-way points farming with no daily cap (G-01, High);<br>• append-only enforced only in the model (S-06);<br>• no erasure path, and a privacy policy that predates the ledger (D-02, D-03). |
| Functional correctness and regression stability | 15% | **6.0** | 445 tests green. The ledger, intake, redemption, expiry and digest paths all have dedicated tests.<br>Points lost on:<br>• no working sign-in from InfoDot: no OIDC client, and the old token launch can never succeed because nothing mints tokens (F-01, High);<br>• the Dot.Brain intervention endpoint answers "succeeded" without doing anything (F-02);<br>• the deploy-mechanic action has no duplicate guard (UX-05). |
| UX/UI quality and usability | 15% | **5.0** (code-read; signed-in pages not seen in a browser) | The `/admin/points` back-office is solid and is the pattern to copy.<br>The signed-in shell is not:<br>• CDN Tailwind in production (UX-01);<br>• two navigation bars (UX-02);<br>• a notification bell that can never show anything (UX-03);<br>• a "Dashboard" that repeats the catalogue (UX-04);<br>• no feedback or loading states;<br>• three visual languages. |
| Accessibility | 10% | **5.0** (code-read) | `lang`, reduced motion, the admin tables and the modal focus trap are good.<br>But:<br>• shell text contrast is about 1.8–2.7:1 (A11Y-01);<br>• input focus is invisible (A11Y-02);<br>• icon buttons are announced by their ligature text;<br>• labels are broken or run together;<br>• there is no skip link;<br>• errors are not announced. |
| Email and notification reliability | 10% | **5.5** | The expiry-warning and digest pipelines are well built: one idempotency key per warning, backoff, give-up, a circuit breaker, and no address stored in Dopemine on the default path.<br>Points lost on:<br>• password reset and team invitation mails are sent synchronously with no failure record (EM-01, EM-03);<br>• the production mailer is unverified (EM-02);<br>• the in-app channel is dead (UX-03). |
| Performance and scalability | 10% | **5.5** | Balances are derived in one query per person, with indexes on `user_uuid`, `lot_id` and `contribution_ref`.<br>But:<br>• production is an untuned SQLite file (no busy timeout, default journal, deferred transactions) that also holds sessions, cache and the queue (P-01);<br>• `expireDue` loads every expired lot at once (P-02);<br>• the pair-decay JSON lookups are unindexed (P-03);<br>• nothing has been measured under load. |
| Code quality and architecture | 10% | **6.5** | One writer for the ledger, small focused services, and comments that explain decisions.<br>Points lost on:<br>• 75 PHPStan errors, not gated (Q-01);<br>• correctness that depends on SQLite lock order rather than explicit locks (S-04);<br>• dead code: the ecosystem-token path, `/api/user`, and the ecosystem registry still listing discontinued platforms (Q-02). |
| Infrastructure and operational reliability | 10% | **5.0** | Strong deploy hygiene: flock-serialised crontab writes with read-back, an app-folder probe, the scheduler watchdog, and a Guardian health endpoint.<br>Points lost on:<br>• the nightly backup of the ledger is paused by the cron order, with only the fleet `backups.yml` left and its cadence unproven for this app (O-01, High);<br>• deploy is not pinned to a CI-green SHA (O-02);<br>• no `security.txt` or disclosure policy (O-03);<br>• no Dependabot (O-04). |
| **Weighted total** | 100% | **5.4 / 10** | 1.00 + 0.90 + 0.75 + 0.50 + 0.55 + 0.55 + 0.65 + 0.50 |

**Gate:** the brief forbids a high score while a data-integrity or security High is open. Five Highs are open (S-01,
S-02, D-01, G-01, F-01) plus O-01. No Critical was found: the race test and the code show that the ledger cannot
double-pay or overspend today.

## 3. Findings register

Severity per the brief: Critical (immediate integrity or production risk), High, Medium, Low.

### Security, ledger integrity and platform authentication
| ID | Sev | Finding | Evidence |
| --- | --- | --- | --- |
| S-01 | **High** | The server-to-server signature (HMAC over timestamp + body) does not cover the method, path or query, and there is no nonce cache. One captured signed request can be reused within the 300 s window against other endpoints or other ids. | `IngestSignature.php:13-19`; `VerifyPointsSignature.php`; `PointsSummaryController.php`; private file |
| S-02 | **High** | `server-logs.yml` tails the production Laravel log into the Actions log of a **public** repository. It has never been run, but one run would publish whatever the log holds (user uuids, exception context). This is the same issue fixed on Dot.Press | `.github/workflows/server-logs.yml:24-37` |
| S-03 | Medium | One shared secret per platform grants every capability: award, spend on behalf of any person, read any person's history, pull warnings and digests. There is no per-capability key and no event-type allowlist beyond the `type` prefix. | `config/points.php:9-14`; `routes/api.php` |
| S-04 | Medium | Spending and awarding do not lock the rows they read (`openLots`, the `already` count, the daily cap). On SQLite they are safe today only because `RewardRedemptions` takes the write lock first (stock UPDATE), and concurrent awards fail with "database is locked" (the outbox then retries). On MySQL or Postgres, two different rewards for one person could both pass the balance check. | `PointsLedger.php:32-87, 130-171`; `RewardRedemptions.php:39-67`; race test |
| S-05 | Medium | A reversal finds awards by `contribution_ref` alone. The ledger has no `platform` column, so once a second platform awards points, one platform's reversal could hit another platform's award with the same ref. | `ContributionEventProcessor.php:510-534` |
| S-06 | Medium | Append-only is enforced in the Eloquent model only (`updating`/`deleting` throw). A query-builder update or delete, a tinker session or a migration can rewrite history, and there is no hash chain to detect it. There is also no reconciliation command: nothing checks that no lot is below zero, or that every redeem points to a lot. | `LedgerEntry.php:39-47` |
| S-07 | Medium | CSP is report-only and allows `'unsafe-inline' 'unsafe-eval'` plus a CDN script host | live headers; `SecurityHeaders.php` |
| S-08 | Low | The redemption replay lookup uses `LIKE key:%`. `_` is allowed in caller keys and is a LIKE wildcard, so one key can match another key of the same person. | `PointsLedger.php:134`; `RewardRedemptions.php:100` |
| S-09 | Low | `/api/intelligence/interventions` and `/api/user` sit behind Sanctum tokens that this app never issues (`Features::api()` is off). This is unused attack surface. | `routes/api.php:14-24`; `config/jetstream.php:63` |
| S-10 | Low | No `security.txt`; HSTS has no `includeSubDomains` | live 404 |
| G-01 | **High** | Abuse: `answer.accepted` and `solution.verified` (10 points each) have no daily cap. Pair decay only reduces **reciprocal** pairs, so a second account that only ever accepts or verifies one person's answers is never reduced, and three-account rings evade the pair check. Points convert to billing credit and marketplace rewards. | `RewardRuleSeeder.php:19-29`; `PointsLedger.php:293-330`; private file |
| G-02 | Medium | No per-actor limit: one account can accept or verify for any number of authors per day. No abuse report in the back-office (top earners, top approvers, velocity). | `PointsLedger.php`; `/admin/points` |
| G-03 | Low | `user_uuid` and `actor_uuid` are taken on trust from the signed caller, so a compromised InfoDot means unlimited awards within the caps. The blast radius is bounded only by the caps (see G-01). | design; `ContributionEventController.php` |

### Data protection (POPIA)
| ID | Sev | Finding | Evidence |
| --- | --- | --- | --- |
| D-01 | **High** | Account deletion cascades into shared data. `mechanic_outcomes.recorded_by` and `wellbeing_observations.recorded_by` are `cascadeOnDelete` to `users`, and self-service deletion is on. Deleting one account erases the wellbeing evidence other teams rely on for the ethics gate. Deleting a team owner purges their teams, and with them the deployments and outcomes recorded by other members. The same class of finding was Critical/High on Projects, Engage and Tasks. | `2026_08_09_130001…:28,33`; `2026_08_09_130002…:28`; `DeleteUser.php:20-42`; `config/jetstream.php:65` |
| D-02 | Medium | There is no erasure or pseudonymisation path for a person in the ledger, contributions, reward events or redemptions when they close their InfoDot account (no `infodot.user.closed` event), and no stated retention period for ledger data. The append-only design needs a documented POPIA basis (s14 retention for audit) and a uuid-tombstone procedure. | `ContributionEventProcessor::SUPPORTED`; schema |
| D-03 | Medium | The privacy policy (last updated 6 August 2026) does not mention Dot Points, the ledger, contribution tracking, the 12-month lifetime, or the Dot.Notify transfer of an email address on the `notify` path. Its retention text is "a reasonable period" | `resources/markdown/policy.md:1,43` |
| D-04 | Low | The `notify` delivery path sends a person's email address to Dot.Notify. That is acceptable, but it is not in a processing record | `ExpiryWarnings.php:143-148` |

### Functional correctness
| ID | Sev | Finding | Evidence |
| --- | --- | --- | --- |
| F-01 | **High** | No working sign-in from InfoDot. The repository has no OIDC client (the fleet standard since R-20/R-54), and `/login` is a local password form. The legacy `/auth/ecosystem` POST looks up a Sanctum token that nothing in this app ever creates, so it can never succeed. Only accounts with a local password can get in. | `EcosystemAuthController.php:81-96`; no `createToken` anywhere; live `/login` 200 |
| F-02 | Medium | `POST /api/intelligence/interventions` answers `execution_status: succeeded` and "Deployed [...]" without deploying, recording or notifying anything. This is a success that does not happen, which the brief forbids. | `InterventionController.php:57-66 (`succeeded` at :60)` |
| F-03 | Low | `points:expire` is paused by the cron order. Balances stay correct (expired lots are never spendable), but the history shows no `expire` entries until it runs again | `routes/console.php`; `config/dot_cron.php` |
| F-04 | Low | `MechanicCatalog` dispatches `mechanic-deployed` and nothing listens for it; repeated clicks create duplicate active deployments | `MechanicCatalog.php:123`; `DeployMechanic.php` |

### UX/UI and accessibility (code-read and live guest pages; signed-in pages not yet seen in a browser)
| ID | Sev | Finding | Evidence |
| --- | --- | --- | --- |
| UX-01 | **High** | Every signed-in page loads the Tailwind CDN script instead of the Vite build, so the CSP cannot be enforced without breaking the shell | `layouts/app.blade.php:14-15` |
| UX-02 | **High** | Two navigation bars: the custom sidebar and topbar, plus the stock Jetstream nav, which is not offset for the sidebar | `layouts/app.blade.php:198`; `navigation-menu.blade.php` |
| UX-03 | **High** | The notification bell can never show anything: no Notification classes and no `notify()` calls. A refresh event is wired to "mark all as read" | `NotificationBell.php:37` |
| UX-04 | Medium | The "Dashboard" duplicates the catalogue (h1 "Mechanic Catalog"); its 4-column grid has no breakpoint | `dashboard.blade.php:5,10` |
| UX-05 | Medium | No success feedback, no loading states, no confirmation on Retire; the deployments table has no overflow wrapper | `mechanic-deployments.blade.php:2,30` |
| UX-06 | Medium | Three visual languages (paper/gold guest pages and mail, dark indigo shell, grey Jetstream profile); 98 hard-coded hex values and 57 inline styles in the catalogue. The dark-mode toggle only affects the Jetstream sub-pages | views |
| UX-07 | Low | Copy cites internal wiki sections ("wiki.md §6"); one `<title>` for every page; "Certify" is disabled with no reason given | views |
| A11Y-01 | **High** | Shell text contrast is about 1.8–2.7:1 (#3f3f46 or #52525b on near-black) | `layouts/app.blade.php:45,49,71`; `dashboard`; catalogue |
| A11Y-02 | **High** | `.dot-input` removes the outline in favour of an almost invisible shadow; nav, topbar and button classes have no focus style | `layouts/app.blade.php:69` |
| A11Y-03 | Medium | Icon-only buttons are announced as "dark_mode" or "notifications"; the bell has no `aria-expanded` and does not close on Escape | `layouts/app.blade.php:185-195` |
| A11Y-04 | Medium | Wrong `for`/`id` pairings and run-together labels ("Statusfilter"); errors not linked to their fields or announced; no skip link | catalogue, deployments views |
| A11Y-05 | Low | Heading jumps (h1→h3, auth pages with no h1); table without caption or scope; touch targets under 24 px | views; live `/login` |

### Email and notifications
Inventory: password reset (Fortify, synchronous), team invitation (Jetstream, synchronous), 30-day expiry warning (InfoDot
pulls it by default; Dot.Notify push optional), weekly/monthly digest (InfoDot pulls; off by default), in-app bell
(never written). Email verification is off; registration is closed.

| ID | Sev | Finding | Evidence |
| --- | --- | --- | --- |
| EM-01 | Medium | The invitation row is written before a synchronous send: an SMTP failure returns 500 and leaves a row that blocks the retry | `InviteTeamMember.php:32-37` |
| EM-02 | Medium | The production mailer is unverified (`.env.example` defaults to `log`); no smoke check covers mail | `.env.example:44` (**Owner**: confirm host `MAIL_*`) |
| EM-03 | Medium | Reset and invitation mails are not queued and failures are not recorded | Fortify/Jetstream defaults |
| EM-04 | Low | An expiry warning whose recipient becomes unaddressable stays pending and is retried every hour, with no back-office view of stuck or failed rows | `ExpiryWarnings.php:130-136` |
| EM-05 | Low | Invitation copy leads people without an account to a sign-in wall they cannot pass; `POINTS_EXPIRY_DELIVERY` is missing from `.env.example` | views; `.env.example` |

### Performance and scalability
| ID | Sev | Finding | Evidence |
| --- | --- | --- | --- |
| P-01 | Medium | Production SQLite has no tuning: `busy_timeout`, `journal_mode` and `synchronous` are all null, and transactions are DEFERRED. The same file holds sessions, cache and the queue. Any tuning must be tested against concurrent spends: on Dot.Design a lock-holding fix broke concurrent saves. | `config/database.php` sqlite block |
| P-02 | Low | `expireDue` and `dueForExpiryWarning` load every matching lot in one query with no chunking | `PointsLedger.php:262-278, 350-357` |
| P-03 | Low | Pair decay filters on `meta->accepted_by` / `verified_by` / `approved_by` with no index; the cost grows with the ledger | `PointsLedger.php:324-330` |
| P-04 | Low | No load or latency measurement exists for the intake or the summary endpoint | none |

### Code quality
| ID | Sev | Finding | Evidence |
| --- | --- | --- | --- |
| Q-01 | Medium | PHPStan reports 75 errors and is not a CI gate. Some are real: an enum/string mismatch in `Mechanic.php:65,95` and `InterventionController.php:44` means the "certified" comparisons are typed as never true | `phpstan analyse` |
| Q-02 | Low | Dead or stale code: the ecosystem-token sign-in, `/api/user`, the `ecosystem.php` registry listing Billing and Farms (discontinued 2026-11-13), and Dot.Billing mentions in `RewardRedemptions` | files named |

### Infrastructure and operations
| ID | Sev | Finding | Evidence |
| --- | --- | --- | --- |
| O-01 | **High** | The nightly SQLite backup of the ledger (`dopemine:backup-database`) is paused by the essential-only cron order. The only remaining copy is the fleet's InfoDot `backups.yml`, and its cadence for this app has not been shown. The ledger, redemptions and catalogue exist nowhere else. | `routes/console.php`; `EssentialCron.php:13` (**Owner**: decide whether the backup counts as essential) |
| O-02 | Medium | Deploy resets to `origin/main` at run time; it is not pinned to the SHA that CI passed, and it does not wait for CI | `deploy.yml:77-82` |
| O-03 | Low | No `SECURITY.md`/`security.txt`; no incident or restore runbook for the ledger in the repository | repository; live |
| O-04 | Low | No Dependabot; composer and npm audits are informational only | `ci.yml` |

## 4. Remediation plan (one PR per phase, merged on green CI, deployed only on the owner's word after a verified backup)

Order follows the brief (integrity and security first). Each phase adds regression tests and updates this register.

| Phase | Scope | Findings | Notes |
| --- | --- | --- | --- |
| **EA-1** | Platform authentication: signature v2 covering method, path, sorted query, body hash and a nonce, plus a replay cache for the window. v1 is accepted only for a dated migration window. Per-capability keys (award / spend / read / pull), an event-type allowlist per platform, and `platform` recorded on ledger entries with reversals scoped by it | S-01, S-03, S-05, S-08 | **Needs a matching InfoDot `PointsClient` PR in the same release.** The owner sets the new secrets on both hosts |
| **EA-2** | Ledger integrity: explicit row locks / IMMEDIATE transactions around spend and award, tested with a concurrent harness on SQLite and Postgres. A database-level append-only guard (triggers) and a hash chain over entries. A `points:reconcile` command (no lot below zero, every redeem has a lot, the chain is intact), scheduled and wired into Guardian health. SQLite tuning (WAL, busy timeout), proven not to block concurrent spends | S-04, S-06, P-01 | The Dot.Design lesson applies: measure concurrency before and after |
| **EA-3** | Abuse controls: daily caps on `answer.accepted` and `solution.verified`, a per-actor daily limit, one-way and ring detection (repeated one-direction approvals, small closed groups), and a back-office abuse view (velocity, top approvers) | G-01, G-02, G-03 | **Owner decides the cap values**; the seeder change adds rule versions, it never edits history |
| **EA-4** | Deletion and POPIA: the `recorded_by` foreign keys become `nullOnDelete` (evidence kept); team purge refuses or keeps outcomes recorded by others; an `infodot.user.closed` event pseudonymises a person's uuid across ledger-adjacent tables, with the ledger keeping a tombstone. Privacy policy and processing record updated | D-01..D-04 | Policy wording needs the owner's approval |
| **EA-5** | Sign-in and function: the fleet OIDC client against InfoDot (`/login` → `/sso/login`), the dead token path removed; the intervention endpoint either records a real deployment or answers honestly; discontinued platforms removed; deploy duplicate guard | F-01, F-02, F-04, S-09, Q-02 | Owner registers the OIDC client in InfoDot and sets the client secret on the host |
| **EA-6** | Operations and CI: `server-logs.yml` removed or reduced to redacted counts; deploy pinned to a CI-green SHA; PHPStan fixed and gated; Dependabot; `SECURITY.md` and `security.txt`; a ledger restore runbook with a timed restore test | S-02, O-02..O-04, Q-01, S-10 | **Owner decides O-01** (backup essential or not) |
| **EA-7** | Signed-in shell UX and accessibility through the design skills (control-room direction, Impeccable check before done): Vite instead of the CDN, one navigation, a real or removed bell, a points-aware dashboard, contrast, focus, labels, skip link, loading and feedback states; then the CSP is enforced | UX-01..07, A11Y-01..05, S-07 | Browser sweep at 3 widths, axe, keyboard pass |
| **EA-8** | Email: queued reset and invitation mails with failure records, invitation transaction, stuck-warning handling and a back-office view, mail smoke check | EM-01..05 | Owner confirms the host mailer (EM-02) |
| **EA-9** | Performance: chunked expiry jobs, JSON-path index or denormalised actor column for pair decay, a load test of intake, summary and redemption on the production driver | P-02..P-04 | Numbers recorded here |
| **EA-10** | Independent re-score by fresh reviewers who did not do the work, with the final report (`EA_FINAL_REPORT.md`, the brief's phase 13 deliverables) | all | |

## 5. Owner items (listed, not done)

1. **Merge go-ahead** for this EA-0 PR and each later phase; deploy instruction per phase.
2. **O-01**: decide whether the Dopemine ledger backup is "essential" under the cron order, or confirm the InfoDot
   `backups.yml` run cadence for this app.
3. **EA-1**: generate and set the new per-capability secrets on the Dopemine and InfoDot hosts (`.env`).
4. **EA-3**: daily-cap values for accepted and verified answers, and the per-actor limit.
5. **EA-5**: register Dot.Dopemine as an OIDC client in InfoDot; set the client id and secret on the host.
6. **EM-02**: confirm the production `MAIL_*` settings for Dopemine.
7. **D-03**: approve the updated privacy policy wording.
8. Branch protection on `main` (required CI checks), if wanted.
