<?php

namespace App\Http\Requests\TikTok;

use Illuminate\Foundation\Http\FormRequest;

class TikTokCallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => 'required|string|min:1',
            'state' => 'required|string|min:1',
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Authorization code is required',
            'code.string' => 'Authorization code must be a string',
            'state.required' => 'State parameter is required',
            'state.string' => 'State parameter must be a string',
        ];
    }
}
