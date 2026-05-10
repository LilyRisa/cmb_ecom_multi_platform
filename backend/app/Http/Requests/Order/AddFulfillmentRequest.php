<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

class AddFulfillmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'carrier' => ['nullable', 'string', 'max:100'],
            'shipping_method' => ['nullable', 'string', 'max:100'],
            'label_url' => ['nullable', 'url', 'max:500'],
            'tracking_url' => ['nullable', 'url', 'max:500'],
            'shipped_at' => ['nullable', 'date'],
        ];
    }
}
