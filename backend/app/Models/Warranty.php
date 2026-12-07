<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Warranty extends Model
{
    use BelongsToBrand, HasFactory;

    public const STATUS_PENDING = 'pending_review';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_VOIDED = 'voided';

    /** Statuses that "hold" a serial: only one per brand and serial. */
    public const CURRENT_STATUSES = [self::STATUS_ACTIVE, self::STATUS_PENDING];

    protected $fillable = [
        'brand_id', 'buyer_id', 'product_model_id', 'serial_number_id', 'serial', 'purchase_date',
        'retailer_name', 'retailer_city', 'receipt_path', 'receipt_sha256', 'status', 'warranty_start',
        'warranty_end', 'registered_at', 'source', 'review_flags', 'reviewed_by', 'reviewed_at',
        'rejection_reason',
    ];

    protected $casts = ['brand_id' => 'integer', 'buyer_id' => 'integer', 'product_model_id' => 'integer', 'serial_number_id' => 'integer', 'reviewed_by' => 'integer',
        'purchase_date' => 'date:Y-m-d',
        'warranty_start' => 'date:Y-m-d',
        'warranty_end' => 'date:Y-m-d',
        'registered_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'review_flags' => 'array',
    ];

    protected $hidden = ['receipt_path', 'serial_lock'];

    protected static function booted(): void
    {
        static::saving(function (Warranty $warranty) {
            $warranty->serial_lock = in_array($warranty->status, self::CURRENT_STATUSES, true)
                ? $warranty->serial
                : null;
        });
    }

    public function daysRemaining(?Carbon $today = null): ?int
    {
        if (! $this->warranty_end) {
            return null;
        }
        $today ??= Carbon::today();

        return (int) $today->copy()->startOfDay()->diffInDays($this->warranty_end->copy()->startOfDay(), false);
    }

    public function hasReceipt(): bool
    {
        return (bool) $this->receipt_path;
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function productModel(): BelongsTo
    {
        return $this->belongsTo(ProductModel::class);
    }

    public function serialNumber(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class);
    }

    public function extensions(): HasMany
    {
        return $this->hasMany(WarrantyExtension::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    public function recallNotices(): HasMany
    {
        return $this->hasMany(RecallNotice::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'reviewed_by');
    }
}
