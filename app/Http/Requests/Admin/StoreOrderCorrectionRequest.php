<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'correction_type' => ['required', Rule::in(['unlock_completed', 'fix_shipping_status', 'edit_items', 'fix_return_shipping'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'new_status' => ['nullable', Rule::in(['sedang_diproses', 'sedang_dikirim', 'pesanan_selesai', 'retur', 'dibatalkan'])],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.product_id' => ['required_with:items', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required_with:items', 'integer', 'min:1'],
            'items.*.selling_price_per_pcs' => ['required_with:items', 'numeric', 'min:0'],
            'shipping_bearer' => ['nullable', Rule::in(['marketplace', 'seller'])],
            'return_shipping_cost' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
