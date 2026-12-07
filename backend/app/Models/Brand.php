<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Brand extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'logo_path', 'primary_color', 'support_email', 'support_phone', 'website',
        'warranty_terms_text', 'privacy_text', 'marketing_consent_text', 'alert_settings',
        'registration_window_days', 'auto_approve', 'require_receipt', 'extension_offer_text',
        'extension_offer_url', 'points_per_registration', 'points_expiry_months',
    ];

    protected $casts = [
        'alert_settings' => 'array',
        'auto_approve' => 'boolean',
        'require_receipt' => 'boolean',
        'registration_window_days' => 'integer',
        'points_per_registration' => 'integer',
        'points_expiry_months' => 'integer',
    ];

    protected $appends = ['logo_url'];

    protected static function booted(): void
    {
        static::creating(function (Brand $brand) {
            $defaults = config('warrantyloop.brand_defaults');
            $brand->primary_color ??= $defaults['primary_color'];
            $brand->alert_settings ??= $defaults['alert_settings'];
            $brand->registration_window_days ??= $defaults['registration_window_days'];
            $brand->auto_approve ??= $defaults['auto_approve'];
            $brand->require_receipt ??= $defaults['require_receipt'];
            $brand->points_per_registration ??= $defaults['points_per_registration'];
            $brand->points_expiry_months ??= $defaults['points_expiry_months'];
        });
    }

    /** @return int[] days before warranty_end when an expiry reminder is sent */
    public function expiryAlertDays(): array
    {
        $days = $this->alert_settings['expiry_days'] ?? config('warrantyloop.brand_defaults.alert_settings.expiry_days');

        return collect($days)->map(fn ($d) => (int) $d)->filter(fn ($d) => $d > 0)->unique()->sortDesc()->values()->all();
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function publicPayload(): array
    {
        return [
            'name' => $this->name,
            'slug' => $this->slug,
            'logo_url' => $this->logo_url,
            'primary_color' => $this->primary_color,
            'support_email' => $this->support_email,
            'support_phone' => $this->support_phone,
            'website' => $this->website,
            'warranty_terms_text' => $this->warranty_terms_text,
            'privacy_text' => $this->privacy_text,
            'marketing_consent_text' => $this->marketing_consent_text,
            'require_receipt' => $this->require_receipt,
            'extension_offer_text' => $this->extension_offer_text,
            'extension_offer_url' => $this->extension_offer_url,
        ];
    }

    public function staffUsers(): HasMany
    {
        return $this->hasMany(StaffUser::class);
    }

    public function productModels(): HasMany
    {
        return $this->hasMany(ProductModel::class);
    }
}
