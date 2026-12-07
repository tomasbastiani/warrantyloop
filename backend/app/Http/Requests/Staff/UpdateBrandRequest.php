<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBrandRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['auto_approve', 'require_receipt'] as $flag) {
            if ($this->has($flag)) {
                $this->merge([$flag => filter_var($this->input($flag), FILTER_VALIDATE_BOOLEAN)]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:120',
            'primary_color' => ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'support_email' => 'nullable|email|max:190',
            'support_phone' => 'nullable|string|max:40',
            'website' => 'nullable|url|max:190',
            'warranty_terms_text' => 'nullable|string|max:20000',
            'privacy_text' => 'sometimes|required|string|max:20000',
            'marketing_consent_text' => 'nullable|string|max:5000',
            'expiry_days' => 'sometimes|array|max:10',
            'expiry_days.*' => 'integer|min:1|max:730',
            'registration_window_days' => 'sometimes|integer|min:1|max:3650',
            'auto_approve' => 'sometimes|boolean',
            'require_receipt' => 'sometimes|boolean',
            'extension_offer_text' => 'nullable|string|max:2000',
            'extension_offer_url' => 'nullable|url|max:190',
            'points_per_registration' => 'sometimes|integer|min:0|max:100000',
            'points_expiry_months' => 'sometimes|integer|min:0|max:120',
            'logo' => 'sometimes|image|mimes:png,jpg,jpeg,webp,svg|max:2048',
        ];
    }

    public function attributes(): array
    {
        return ['primary_color' => 'color', 'expiry_days' => 'días de aviso'];
    }
}
