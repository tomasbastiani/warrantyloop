<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class StaffUser extends Authenticatable
{
    use BelongsToBrand, HasApiTokens, HasFactory;

    public const ROLE_OWNER = 'owner';

    public const ROLE_SUPPORT = 'support';

    public const ROLE_TECHNICIAN = 'technician';

    public const ROLES = [self::ROLE_OWNER, self::ROLE_SUPPORT, self::ROLE_TECHNICIAN];

    protected $fillable = ['brand_id', 'service_center_id', 'name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['brand_id' => 'integer', 'service_center_id' => 'integer', 'is_active' => 'boolean'];

    public function setPasswordAttribute($value): void
    {
        // Already-hashed values (bcrypt/argon) are stored as-is; plain text is hashed.
        $this->attributes['password'] = password_get_info((string) $value)['algo'] ? $value : \Illuminate\Support\Facades\Hash::make($value);
    }

    public function serviceCenter(): BelongsTo
    {
        return $this->belongsTo(ServiceCenter::class);
    }

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isSupport(): bool
    {
        return $this->role === self::ROLE_SUPPORT;
    }

    public function isTechnician(): bool
    {
        return $this->role === self::ROLE_TECHNICIAN;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }
}
