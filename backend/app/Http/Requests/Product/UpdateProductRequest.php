<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $productId = $this->route('product');

        return [
            'name' => 'sometimes|required|string|max:500',
            'sku' => 'nullable|string|max:100|unique:products,sku,' . $productId . ',id,tenant_id,' . tenant()->id,
            'description' => 'nullable|string',
            'cost_price' => 'nullable|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:draft,active,archived',
            'category' => 'nullable|string|max:255',
            'weight' => 'nullable|numeric|min:0',
            'attributes' => 'nullable|array',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:100',
            'notes' => 'nullable|string',
            'variants' => 'nullable|array',
            'variants.*.id' => 'nullable|integer|exists:product_variants,id',
            'variants.*.name' => 'required_with:variants|string|max:255',
            'variants.*.sku' => 'nullable|string|max:100',
            'variants.*.barcode' => 'nullable|string|max:100',
            'variants.*.cost_price' => 'nullable|numeric|min:0',
            'variants.*.selling_price' => 'nullable|numeric|min:0',
            'variants.*.weight' => 'nullable|numeric|min:0',
            'variants.*.options' => 'nullable|array',
            'variants.*.options.*' => 'string',
            'variants.*.is_active' => 'nullable|boolean',
            'images' => 'nullable|array',
            'images.*' => 'required|url|max:1000',
            'primary_image_index' => 'nullable|integer|min:0',
        ];
    }
}
