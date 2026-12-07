<?php

namespace App\Http\Requests\Buyer;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:120',
            'phone' => 'nullable|string|max:40',
            'province' => 'nullable|string|max:80',
            'city' => 'nullable|string|max:120',
            'marketing_consent' => 'sometimes|boolean',
        ];
    }
}
