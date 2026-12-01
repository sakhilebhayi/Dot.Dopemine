<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One redemption of a reward by one person, paid for with points from the ledger.
 *
 * @property int $id
 * @property string $uuid
 * @property string $idempotency_key
 * @property string $user_uuid
 * @property int $reward_id
 * @property int $points
 * @property string $status
 * @property string|null $fulfilment_ref
 * @property string|null $fulfilled_by
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Reward $reward
 */
class Redemption extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(fn (self $r) => $r->uuid ??= (string) Str::uuid());
    }

    /** @return BelongsTo<Reward, $this> */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }
}
