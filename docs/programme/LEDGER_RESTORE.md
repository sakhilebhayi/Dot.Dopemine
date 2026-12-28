# Dot.Dopemine: backup, restore and incident runbook

EA-6 (O-01, O-03). Production is one SQLite file (`database/database.sqlite` in the app folder on the shared cPanel
host) holding the Dot Points ledger, redemptions, the mechanic catalogue, sessions, cache and the queue.

## Backups

| Layer | What | Where | State (2026-12-01) |
| --- | --- | --- | --- |
| Fleet backup (primary) | InfoDot `backups.yml` (`tools/backup-host.sh`, `~/bin/dot-backup`): database, `.env`, uploads, encrypted on the host, retention applied per app | `~/dot-backups` on the host | **Working.** 16 Dopemine archives kept. Run `dopemine-20261201-160027`: `verify ok`, integrity ok, 29 tables, 182 rows. |
| App's own nightly copy | `dopemine:backup-database` (`BackupSqliteDatabase`) at 02:25 | `storage/backups/` | **Paused** by the owner's essential-only cron order (`config/dot_cron.php`). Owner decision O-01. |

Before every deploy: `backups.yml` mode `run`, keys `dopemine`, then mode `verify`, keys `dopemine`. Every line must say
`verify ok`.

## Measured restore (RTO evidence)

`backups.yml` mode `restore-test`, keys `dopemine`, 2026-12-01 16:22 UTC (run 46690281509): archive 28,704 bytes,
extracted 536 KB, **restored and integrity-checked in 1.79 s** into a scratch folder (the live app is never touched).
RPO is the age of the newest archive: run a backup before any risky change.

## Restoring production (owner or operator, on the host)

1. `php artisan down` in the app folder.
2. Copy the live file aside: `cp database/database.sqlite database/database.sqlite.before-restore-$(date +%s)`.
3. Decrypt and unpack the chosen archive with the fleet tool (`~/bin/dot-backup restore-test dopemine` shows where it
   unpacks; copy the `database.sqlite` from there over `database/database.sqlite`).
4. `php artisan migrate --force` (a restore from before a release needs that release's migrations).
5. **`php artisan points:reconcile`**: must say "Ledger reconciled ... no problems". A restored ledger whose hash chain
   or account heads do not reconcile is not the ledger that was backed up: stop and investigate.
6. `php artisan up`, then check `/up`, `/up/scheduler` and Guardian `/guardian/health` (`points_ledger` healthy).
7. Points awarded or spent after the archive was taken are lost from Dopemine; InfoDot's points outbox re-sends any
   award event that Dopemine did not acknowledge, and the event ids make the re-sends idempotent. Redemptions made in
   the gap must be checked by hand against InfoDot.

### If production runs on MariaDB (not the case yet)

`dopemine:backup-database` then writes `storage/backups/dopemine-<time>.sql.gz` with the server's own dump tool, reads it back to the end and checks
that every table is in it. It fails, and so stops a deploy, when there is no copy.

1. `php artisan down`.
2. Restore into a new, empty database: `gunzip -c <copy> | mariadb <new database>`. The two triggers that keep the ledger append-only come with it.
3. Point `DB_DATABASE` at the new database, then `php artisan config:cache`.
4. Steps 4 to 7 above, `points:reconcile` included.

The database user needs the TRIGGER right. Moving the data: `scripts/database/copy-sqlite-to-mariadb.php`, then `points:reconcile`.

## Ledger incident (reconciliation failure)

`points:reconcile` (also on every deploy and in Guardian `points_ledger`) failing means an entry was changed, removed
or forged outside the application, or a lot went below zero.

1. Do not "fix" the ledger in place: it is append-only and the database refuses edits. Corrections are new entries
   (reversals) through the application.
2. Run `php artisan points:reconcile --json` on the host and keep the output (entry and lot ids only).
3. Compare the failing entries with the newest verified backup (restore-test unpacks it in a scratch folder).
4. Freeze spending if needed: set the affected rewards inactive in `/admin/points/rewards`.
5. Report to the owner with the ids, the backup comparison and the decision (restore, or reverse by new entries).

## Rollback of a release

`deploy.yml` deploys the exact commit its CI run passed. To roll back, revert the merge on `main` (a PR, CI green) and
deploy again; migrations that add tables or columns are backwards compatible with the previous release. The append-only
triggers (EA-2) stay in place on a rollback.
