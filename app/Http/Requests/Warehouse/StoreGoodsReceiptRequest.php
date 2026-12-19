<?php

namespace App\Http\Requests\Warehouse;

use Illuminate\Foundation\Http\FormRequest;

class StoreGoodsReceiptRequest extends FormRequest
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
            'supplier' => ['nullable', 'string', 'max:150'],
            'receipt_date' => ['required', 'date'],
            'reference_note' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.buy_hpp_per_pcs' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'receipt_date.required' => 'Tanggal barang masuk wajib diisi.',
            'reference_note.required' => 'Nomor nota barang masuk wajib diisi.',
            'items.required' => 'Minimal satu produk harus dimasukkan.',
            'items.min' => 'Minimal satu produk harus dimasukkan.',
            'items.*.product_id.required' => 'Produk wajib dipilih.',
            'items.*.product_id.exists' => 'Produk tidak ditemukan.',
            'items.*.qty.required' => 'Qty wajib diisi.',
            'items.*.qty.min' => 'Qty wajib lebih dari 0.',
            'items.*.buy_hpp_per_pcs.required' => 'Harga beli / pcs wajib diisi.',
            'items.*.buy_hpp_per_pcs.min' => 'Harga beli / pcs tidak boleh negatif.',
        ];
    }
}
