<?php

namespace App\Http\Requests\CS;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'cs'], true);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['sedang_diproses', 'sedang_dikirim', 'pesanan_selesai', 'retur', 'dibatalkan'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
