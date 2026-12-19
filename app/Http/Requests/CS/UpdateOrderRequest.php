<?php

namespace App\Http\Requests\CS;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        /** @var Order|null $order */
        $order = $this->route('order');

        return $user !== null && $order !== null && $user->can('update', $order);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama_penerima' => ['required', 'string', 'max:255'],
            'courier_id' => ['required', 'integer', 'exists:couriers,id'],
            'no_resi' => ['nullable', 'string', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:200'],
            'edit_reason' => ['required', 'string', 'max:500'],
            'cs_warning_reason' => ['nullable', 'string', 'max:500'],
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
            'nama_penerima.required' => 'Nama penerima wajib diisi.',
            'courier_id.required' => 'Kurir wajib dipilih.',
            'catatan.max' => 'Catatan maksimal 200 karakter.',
            'edit_reason.required' => 'Alasan edit wajib diisi.',
            'items.required' => 'Minimal harus ada 1 produk dalam pesanan.',
            'items.min' => 'Minimal harus ada 1 produk dalam pesanan.',
            'items.*.qty.min' => 'Qty minimal 1 pcs.',
            'items.*.harga_jual_per_pcs.gt' => 'Harga jual per pcs harus lebih dari 0.',
        ];
    }
}
