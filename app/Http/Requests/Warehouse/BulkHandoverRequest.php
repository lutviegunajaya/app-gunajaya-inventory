<?php

namespace App\Http\Requests\Warehouse;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkHandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'gudang'], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['required', 'integer', 'exists:orders,id'],
            'courier_id' => ['required', 'integer', 'exists:couriers,id'],
            'pickup_session' => ['required', 'string', Rule::in(['12:00', '16:00'])],
            'method' => ['required', 'string', Rule::in(['scan', 'manual_type', 'manual_force'])],
            'manual_reason' => [
                Rule::requiredIf(fn () => $this->input('method') === 'manual_force'),
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_ids.required' => 'Pilih minimal 1 pesanan untuk diserahkan ke kurir.',
            'order_ids.min' => 'Pilih minimal 1 pesanan untuk diserahkan ke kurir.',
            'courier_id.required' => 'Kurir wajib dipilih.',
            'pickup_session.required' => 'Sesi jemputan wajib dipilih.',
            'manual_reason.required' => 'Alasan wajib diisi untuk penandaan manual.',
        ];
    }
}
