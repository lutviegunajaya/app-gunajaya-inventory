<?php

namespace App\Http\Requests\Warehouse;

use Illuminate\Foundation\Http\FormRequest;

class StartPackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'gudang'], true);
    }

    public function rules(): array
    {
        return [
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['integer', 'exists:orders,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_ids.required' => 'Pilih minimal satu order terlebih dahulu.',
            'order_ids.min' => 'Pilih minimal satu order terlebih dahulu.',
        ];
    }
}
