<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceCenter extends Model
{
    use BelongsToBrand, HasFactory;

    protected $fillable = ['brand_id', 'name', 'address', 'city', 'province', 'phone', 'email', 'is_active'];

    protected $casts = ['brand_id' => 'integer', 'is_active' => 'boolean'];

    public function technicians(): HasMany
    {
        return $this->hasMany(StaffUser::class);
    }
}
