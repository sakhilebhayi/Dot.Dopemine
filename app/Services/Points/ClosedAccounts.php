<?php

namespace App\Services\Points;

use Illuminate\Support\Facades\DB;

/**
 * Accounts closed on the platform that knows who they are (EA-4, D-02, event `infodot.user.closed`).
 *
 * Closing keeps the ledger as it is (append-only, the audit trail) and tombstones the uuid: no award, approval, spend,
 * expiry heads-up or digest is made for it afterwards, and pending heads-ups and digests are withdrawn. The uuid is a
 * random identifier that only InfoDot can tie to a person; once InfoDot has erased the person, what is left here no
 * longer identifies anyone (docs/programme/POINTS_PRIVACY.md).
 */
class ClosedAccounts
{
    public static function isClosed(?string $userUuid): bool
    {
        return is_string($userUuid) && $userUuid !== '' && DB::table('closed_accounts')->where('user_uuid', $userUuid)->exists();
    }

    /** @return array{outcome: string, detail: ?string} */
    public function close(string $platform, string $userUuid): array
    {
        return DB::transaction(function () use ($platform, $userUuid): array {
            DB::table('closed_accounts')->insertOrIgnore(['user_uuid' => $userUuid, 'platform' => $platform, 'closed_at' => now()]);

            $warnings = DB::table('expiry_warnings')->where('user_uuid', $userUuid)->where('status', 'pending')->update(['status' => 'moot', 'last_error' => 'account_closed']);
            $digests = DB::table('points_digests')->where('user_uuid', $userUuid)->where('state', 'pending')->update(['state' => 'skipped', 'updated_at' => now()]);

            return ['outcome' => 'closed', 'detail' => "Withdrew {$warnings} expiry heads-up(s) and {$digests} digest(s)."];
        });
    }
}
