<?php

namespace App\Services\Points;

/**
 * The tamper-evidence chain over each person's ledger entries. Every entry stores the hash of the person's previous
 * entry (`prev_hash`, '' for the first) and its own `hash` = SHA-256 over that previous hash and every stored field,
 * exactly as stored. Changing, removing or reordering any entry outside the application breaks the chain from that
 * entry on, which `points:reconcile` reports.
 */
class LedgerChain
{
    /** The stored fields the hash covers, in this order. Adding a field to the ledger means adding it here too. */
    public const FIELDS = ['uuid', 'user_uuid', 'type', 'points', 'rule_key', 'rule_version', 'contribution_ref', 'platform', 'idempotency_key', 'lot_id', 'expires_at', 'reason', 'meta', 'created_at'];

    /** @param  array<string, mixed>  $stored  the row as stored (raw column values, not cast) */
    public static function hash(string $previous, array $stored): string
    {
        $values = [$previous];

        foreach (self::FIELDS as $field) {
            $value = $stored[$field] ?? null;
            $values[] = $value === null ? null : (string) $value;
        }

        return hash('sha256', (string) json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
