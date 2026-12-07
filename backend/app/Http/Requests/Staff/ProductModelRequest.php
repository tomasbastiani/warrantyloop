<?php

namespace App\Http\Requests\Staff;

use App\Models\ProductModel;
use App\Services\SerialValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductModelRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['is_registrable', 'is_active'] as $flag) {
            if ($this->has($flag)) {
                $this->merge([$flag => filter_var($this->input($flag), FILTER_VALIDATE_BOOLEAN)]);
            }
        }
        if ($this->has('sku')) {
            $this->merge(['sku' => mb_strtoupper(trim((string) $this->input('sku')))]);
        }
        foreach (['launch_date', 'serial_pattern', 'serial_hint', 'category', 'description'] as $nullable) {
            if ($this->input($nullable) === '' || $this->input($nullable) === 'null') {
                $this->merge([$nullable => null]);
            }
        }
    }

    public function rules(): array
    {
        $req = $this->isMethod('post') && ! $this->route('model') ? 'required' : 'sometimes';
        $id = $this->route('model')?->id;

        return [
            'sku' => [$req, 'string', 'max:60', Rule::unique('product_models', 'sku')->where('brand_id', $this->user()->brand_id)->ignore($id)],
            'name' => "$req|string|max:160",
            'category' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:5000',
            'warranty_months' => "$req|integer|min:1|max:240",
            'launch_date' => 'nullable|date',
            'serial_validation' => [$req, Rule::in([ProductModel::VALIDATION_NONE, ProductModel::VALIDATION_PATTERN, ProductModel::VALIDATION_LIST])],
            'serial_pattern' => [
                Rule::requiredIf(fn () => $this->input('serial_validation') === ProductModel::VALIDATION_PATTERN),
                'nullable', 'string', 'max:190',
                function ($attr, $value, $fail) {
                    if ($value && ! SerialValidator::isValidPattern($value)) {
                        $fail('La expresión regular no es válida.');
                    }
                },
            ],
            'serial_hint' => 'nullable|string|max:190',
            'is_registrable' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
            'image' => 'sometimes|file|max:'.config('warrantyloop.photos.max_kb'),
        ];
    }

    public function attributes(): array
    {
        return ['serial_pattern' => 'formato de serie', 'warranty_months' => 'meses de garantía'];
    }
}
