# Dot Points: record of processing (POPIA)

EA-4 (findings D-02, D-03, D-04 of `EA_ENTERPRISE_AUDIT.md`). Kept next to the code so it changes with it.

| Item | Record |
| --- | --- |
| Responsible party | BluePin Inc, Information Officer privacy@infodot.co.za (as in the privacy policy) |
| Purpose | Award, show and spend Dot Points for contributions on InfoDot; prevent abuse of the scheme |
| Data subjects | People with an InfoDot account who contribute, or who accept, verify or approve contributions |
| Personal information held | `user_uuid` (random, issued by InfoDot); actor uuids in ledger `meta`; contribution references (no content); points, rule, timestamps; redemptions (reward, status). No name, email or content. |
| Where it lives | `ledger_entries`, `contributions`, `reward_events`, `redemptions`, `expiry_warnings`, `points_digests`, `ledger_accounts`, `closed_accounts` in Dot.Dopemine's database |
| Transfers | InfoDot (server to server, signed). Dot.Notify only on the optional `notify` expiry path: the email address for one message, not stored here (`ExpiryWarnings`). No transfer outside South Africa by Dot.Dopemine itself. |
| Retention | Ledger: kept as the audit trail of every balance (POPIA s14(1)(a)/(c): needed for the purpose and for accountability), append-only by design and enforced by the database (EA-2). Expiry heads-ups and digests: until delivered, skipped or given up. |
| Account closure | InfoDot sends `infodot.user.closed` when the person deletes their InfoDot account. Dot.Dopemine tombstones the uuid (`closed_accounts`): no award, approval, spend, heads-up or digest for it again; pending heads-ups become `moot` and pending digests `skipped`. InfoDot then erases the only link between the uuid and the person, so the remaining rows are de-identified (s6(1)(b)). |
| Local accounts | Back-office administrators only (registration is closed). Deleting one keeps the mechanic evidence they recorded, with `recorded_by` set to null (EA-4, D-01). |
| Security | Signed server-to-server API (signature v2, single-use nonce, per-platform capabilities: EA-1); account locks, hash chain and append-only triggers (EA-2); `points:reconcile`; Guardian `points_ledger` check. |
| Owner decisions open | Approval of the privacy-policy wording (section 6A and 8, updated 1 December 2026). |
