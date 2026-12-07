<?php

namespace App\Http\Requests\Staff;

use App\Models\Recall;
use Illuminate\Foundation\Http\FormRequest;

class RecallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'title' => "{$req}|string|max:200",
            'description' => "{$req}|string|max:5000",
            'instructions' => "{$req}|string|max:5000",
            'severity' => "{$req}|in:".implode(',', Recall::SEVERITIES),
            'criteria' => "{$req}|array",
            'criteria.product_model_ids' => 'nullable|array',
            'criteria.product_model_ids.*' => 'integer',
            'criteria.batches' => 'nullable|array',
            'criteria.batches.*' => 'nullable|string|max:40',
            'criteria.serial_from' => 'nullable|string|max:80',
            'criteria.serial_to' => 'nullable|string|max:80',
            'criteria.manufactured_from' => 'nullable|date_format:Y-m-d',
            'criteria.manufactured_to' => 'nullable|date_format:Y-m-d',
        ];
    }

    public function attributes(): array
    {
        return ['title' => 'título', 'description' => 'descripción', 'instructions' => 'instrucciones', 'severity' => 'severidad', 'criteria' => 'criterios'];
    }
}
