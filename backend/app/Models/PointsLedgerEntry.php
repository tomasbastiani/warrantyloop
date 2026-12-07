<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Immutable ledger row: balances are always computed from it. */
class PointsLedgerEntry extends Model
{
    use BelongsToBrand;

    protected $table = 'points_ledger';

    protected $fillable = ['brand_id', 'buyer_id', 'delta', 'reason', 'reference_type', 'reference_id', 'expires_at'];

    protected $casts = ['brand_id' => 'integer', 'buyer_id' => 'integer', 'reference_id' => 'integer', 'delta' => 'integer', 'expires_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El libro de puntos es inmutable.'));
        static::deleting(fn () => throw new LogicException('El libro de puntos es inmutable.'));
    }
}
