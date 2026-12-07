<?php

namespace App\Http\Requests\Buyer;

use Illuminate\Foundation\Http\FormRequest;

class RequestCodeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'brand_slug' => 'required|string|max:120',
            'email' => 'required|email|max:190',
        ];
    }
}
