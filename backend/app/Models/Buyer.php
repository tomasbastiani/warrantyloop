<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Buyer extends Authenticatable
{
    use BelongsToBrand, HasApiTokens, HasFactory;

    protected $fillable = [
        'brand_id', 'email', 'name', 'phone', 'province', 'city', 'privacy_consent_at',
        'marketing_consent', 'marketing_consent_at', 'last_login_at', 'deleted_requested_at',
    ];

    protected $casts = ['brand_id' => 'integer',
        'privacy_consent_at' => 'datetime',
        'marketing_consent' => 'boolean',
        'marketing_consent_at' => 'datetime',
        'last_login_at' => 'datetime',
        'deleted_requested_at' => 'datetime',
    ];

    public function setEmailAttribute($value): void
    {
        $this->attributes['email'] = mb_strtolower(trim((string) $value));
    }

    public function warranties(): HasMany
    {
        return $this->hasMany(Warranty::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    public function inbox(): HasMany
    {
        return $this->hasMany(BuyerInboxMessage::class);
    }

    public function recallNotices(): HasMany
    {
        return $this->hasMany(RecallNotice::class);
    }

    public function isAnonymized(): bool
    {
        return $this->deleted_requested_at !== null;
    }
}
