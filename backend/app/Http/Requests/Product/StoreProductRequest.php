<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:500',
            'sku' => 'nullable|string|max:100|unique:products,sku,NULL,id,tenant_id,' . tenant()->id,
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
            'variants.*.name' => 'required_with:variants|string|max:255',
            'variants.*.sku' => 'nullable|string|max:100|unique:product_variants,sku,NULL,id,tenant_id,' . tenant()->id,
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

    public function messages(): array
    {
        return [
            'name.required' => 'Tên sản phẩm là bắt buộc',
            'sku.unique' => 'SKU đã tồn tại trong hệ thống',
            'variants.*.name.required_with' => 'Tên biến thể là bắt buộc khi có biến thể',
        ];
    }
}
