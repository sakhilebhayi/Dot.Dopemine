<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * One line of the Dot Points ledger. Append-only: an entry is never edited or removed, a mistake is
 * corrected by a new entry (see App\Services\Points\PointsLedger).
 *
 * @property int $id
 * @property string $uuid
 * @property string $user_uuid
 * @property string $type
 * @property int $points
 * @property string|null $rule_key
 * @property int|null $rule_version
 * @property string|null $contribution_ref
 * @property string|null $platform
 * @property string $idempotency_key
 * @property int|null $lot_id
 * @property Carbon|null $expires_at
 * @property string|null $reason
 * @property array<string, mixed>|null $meta
 * @property Carbon $created_at
 * @property string|null $prev_hash
 * @property string|null $hash
 * @property int $remaining Points left in a lot: selected by PointsLedger's lot queries, not a column.
 * @property-read int|string $awards Number of awards in a group: selected by the digest's per-rule summary, not a column.
 * @property-read int|string $total Points in a group: selected by the digest's per-rule summary, not a column.
 */
class LedgerEntry extends Model
{
    public const AWARD = 'award';

    public const REFUND = 'refund';

    public const REDEEM = 'redeem';

    public const EXPIRE = 'expire';

    public const REVERSE = 'reverse';

    /** Entry types that start a lot of spendable points. */
    public const LOT_TYPES = [self::AWARD, self::REFUND];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'created_at' => 'datetime', 'meta' => 'array', 'points' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $entry): void {
            $entry->uuid ??= (string) Str::uuid();
            $entry->created_at ??= now();
        });

        static::updating(fn () => throw new LogicException('The points ledger is append-only: entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('The points ledger is append-only: entries cannot be deleted.'));
    }

    /**
     * Entries whose idempotency key starts with exactly this text. A LIKE pattern would treat `_` and `%` in a caller's
     * key as wildcards (and SQLite's LIKE ignores case), so one person's key could match another of their keys.
     */
    /**
     * The entries one request wrote: `<key>:<lot id>`. The part after the prefix must be a single segment with no further colon, so a
     * request whose key merely starts with another request's key plus a colon (`abc:1` against `abc`) is never mistaken for it (EA-10).
     */
    public function scopeKeyPrefix(Builder $query, string $prefix): void
    {
        $query->whereRaw('substr(idempotency_key, 1, ?) = ?', [strlen($prefix), $prefix])
            ->whereRaw("substr(idempotency_key, ?) NOT LIKE '%:%'", [strlen($prefix) + 1]);
    }

    public function isLot(): bool
    {
        return in_array($this->type, self::LOT_TYPES, true);
    }
}
