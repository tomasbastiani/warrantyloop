<?php

namespace App\Http\Requests\Staff;

use App\Models\StaffUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffUserRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('staffUser')?->id;
        $creating = $this->isMethod('post');
        $brandId = $this->user()->brand_id;

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'email' => [$creating ? 'required' : 'sometimes', 'email', 'max:190', Rule::unique('staff_users', 'email')->ignore($id)],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'min:8', 'max:190'],
            'role' => [$creating ? 'required' : 'sometimes', Rule::in(StaffUser::ROLES)],
            'service_center_id' => [
                Rule::requiredIf(fn () => $this->input('role') === StaffUser::ROLE_TECHNICIAN),
                'nullable',
                Rule::exists('service_centers', 'id')->where('brand_id', $brandId),
            ],
            'is_active' => 'sometimes|boolean',
        ];
    }

    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if (isset($data['email'])) {
            $data['email'] = mb_strtolower($data['email']);
        }
        if (($data['role'] ?? null) && $data['role'] !== StaffUser::ROLE_TECHNICIAN) {
            $data['service_center_id'] = null;
        }

        return $data;
    }
}
