<?php

namespace App\Http\Requests\CS;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $storeId = $this->integer('store_id') ?: null;

        return $user->can('create', [Order::class, $storeId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'no_pesanan' => ['required', 'string', 'max:100'],
            'nama_penerima' => ['required', 'string', 'max:255'],
            'courier_id' => ['required', 'integer', 'exists:couriers,id'],
            'no_resi' => ['nullable', 'string', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:200'],
            'cs_warning_reason' => ['nullable', 'string', 'max:500'],
            'admin_override' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.harga_jual_per_pcs' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'store_id.required' => 'Toko wajib dipilih.',
            'no_pesanan.required' => 'No. pesanan marketplace wajib diisi.',
            'nama_penerima.required' => 'Nama penerima wajib diisi.',
            'courier_id.required' => 'Kurir wajib dipilih.',
            'catatan.max' => 'Catatan maksimal 200 karakter.',
            'items.required' => 'Minimal harus ada 1 produk dalam pesanan.',
            'items.min' => 'Minimal harus ada 1 produk dalam pesanan.',
            'items.*.qty.min' => 'Qty minimal 1 pcs.',
            'items.*.harga_jual_per_pcs.gt' => 'Harga jual per pcs harus lebih dari 0.',
        ];
    }
}
