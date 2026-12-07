<?php

namespace App\Http\Requests\Buyer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterWarrantyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'product_model_id' => 'required|integer',
            'serial' => 'required|string|max:120',
            'purchase_date' => 'required|date_format:Y-m-d',
            'retailer_name' => 'nullable|string|max:120',
            'retailer_city' => 'nullable|string|max:120',
            'receipt' => 'nullable|file|max:'.config('warrantyloop.photos.max_kb'),
            'source' => ['nullable', Rule::in(['qr_model', 'qr_unit', 'web'])],
        ];
    }

    public function attributes(): array
    {
        return ['serial' => 'número de serie', 'purchase_date' => 'fecha de compra', 'receipt' => 'ticket', 'product_model_id' => 'producto'];
    }
}
