<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductModel extends Model
{
    use BelongsToBrand, HasFactory;

    public const VALIDATION_NONE = 'none';

    public const VALIDATION_PATTERN = 'pattern';

    public const VALIDATION_LIST = 'list';

    protected $fillable = [
        'brand_id', 'sku', 'name', 'category', 'image_path', 'description', 'warranty_months',
        'launch_date', 'serial_validation', 'serial_pattern', 'serial_hint', 'public_token',
        'is_registrable', 'is_active',
    ];

    protected $casts = ['brand_id' => 'integer',
        'launch_date' => 'date:Y-m-d',
        'is_registrable' => 'boolean',
        'is_active' => 'boolean',
        'warranty_months' => 'integer',
    ];

    protected $appends = ['image_url'];

    protected static function booted(): void
    {
        static::creating(function (ProductModel $model) {
            $model->public_token ??= self::newToken();
            $model->warranty_months ??= config('warrantyloop.brand_defaults.warranty_months');
        });
    }

    public static function newToken(): string
    {
        return Str::random(32);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function publicPayload(): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'category' => $this->category,
            'image_url' => $this->image_url,
            'description' => $this->description,
            'warranty_months' => $this->warranty_months,
            'serial_validation' => $this->serial_validation,
            'serial_hint' => $this->serial_hint,
            'public_token' => $this->public_token,
        ];
    }

    public function serialNumbers(): HasMany
    {
        return $this->hasMany(SerialNumber::class);
    }

    public function warranties(): HasMany
    {
        return $this->hasMany(Warranty::class);
    }
}
