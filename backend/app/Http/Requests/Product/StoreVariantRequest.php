<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class StoreVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required_without:options|string|max:255',
            'sku' => 'nullable|string|max:100|unique:product_variants,sku,NULL,id,tenant_id,' . tenant()->id,
            'barcode' => 'nullable|string|max:100',
            'cost_price' => 'nullable|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
            'weight' => 'nullable|numeric|min:0',
            'options' => 'required_without:name|array',
            'options.*' => 'string',
            'is_active' => 'nullable|boolean',
        ];
    }
}
