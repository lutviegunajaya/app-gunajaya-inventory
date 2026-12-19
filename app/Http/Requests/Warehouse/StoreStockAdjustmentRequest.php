<?php

namespace App\Http\Requests\Warehouse;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin', 'gudang') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'adjustment_type' => ['required', Rule::in(['damaged', 'lost', 'correction_add'])],
            'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Pilih produk yang akan disesuaikan.',
            'product_id.exists' => 'Produk tidak ditemukan.',
            'adjustment_type.required' => 'Jenis penyesuaian wajib dipilih.',
            'adjustment_type.in' => 'Jenis penyesuaian tidak valid.',
            'qty.required' => 'Qty penyesuaian wajib diisi.',
            'qty.min' => 'Qty penyesuaian wajib lebih dari 0.',
            'reason.required' => 'Alasan penyesuaian stok wajib diisi.',
            'reason.min' => 'Alasan penyesuaian minimal 3 karakter.',
        ];
    }
}
