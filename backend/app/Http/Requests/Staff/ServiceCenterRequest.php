<?php

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

class ServiceCenterRequest extends FormRequest
{
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => "$req|string|max:120",
            'address' => 'nullable|string|max:190',
            'city' => 'nullable|string|max:120',
            'province' => 'nullable|string|max:80',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:190',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
