<?php

namespace App\Http\Requests\TikTok;

use Illuminate\Foundation\Http\FormRequest;

class TikTokConnectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'store_id' => 'nullable|integer|exists:stores,id',
        ];
    }

    public function messages(): array
    {
        return [
            'store_id.integer' => 'Store ID must be an integer',
            'store_id.exists' => 'Store not found',
        ];
    }
}
