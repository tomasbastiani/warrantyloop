<?php

namespace App\Http\Requests\Buyer;

use Illuminate\Foundation\Http\FormRequest;

class CreateClaimRequest extends FormRequest
{
    public function rules(): array
    {
        $max = config('warrantyloop.claims.max_photos');

        return [
            'warranty_id' => 'required|integer',
            'problem_category_id' => 'required|integer',
            'description' => 'required|string|min:'.config('warrantyloop.claims.min_description').'|max:5000',
            'failure_date' => 'required|date_format:Y-m-d',
            'photos' => "required|array|min:1|max:{$max}",
            'photos.*' => 'file|max:'.config('warrantyloop.photos.max_kb'),
        ];
    }

    public function attributes(): array
    {
        return ['description' => 'descripción', 'failure_date' => 'fecha de falla', 'photos' => 'fotos', 'problem_category_id' => 'categoría'];
    }
}
