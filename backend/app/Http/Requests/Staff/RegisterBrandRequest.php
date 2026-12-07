<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

class RegisterBrandRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'brand_name' => 'required|string|max:120',
            'support_email' => 'nullable|email|max:190',
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:staff_users,email',
            'password' => 'required|string|min:8|max:190',
        ];
    }
}
