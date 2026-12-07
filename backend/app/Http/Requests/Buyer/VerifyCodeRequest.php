<?php

namespace App\Http\Requests\Buyer;

use Illuminate\Foundation\Http\FormRequest;

class VerifyCodeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'brand_slug' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'code' => 'required|string|max:10',
            'name' => 'nullable|string|max:120',
            'privacy_consent' => 'nullable|boolean',
            'marketing_consent' => 'nullable|boolean',
            'province' => 'nullable|string|max:80',
            'city' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:40',
        ];
    }
}
