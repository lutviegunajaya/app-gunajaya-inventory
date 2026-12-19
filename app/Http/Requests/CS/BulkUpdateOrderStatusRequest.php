<?php

namespace App\Http\Requests\CS;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'cs'], true);
    }

    public function rules(): array
    {
        return [
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['required', 'integer', 'exists:orders,id'],
            'status' => ['required', Rule::in(['sedang_diproses', 'pesanan_selesai', 'dibatalkan'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
