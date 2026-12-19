<?php

namespace App\Http\Requests\Warehouse;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreStockOpnameRequest extends FormRequest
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
            'opname_date' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.physical_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $items = $this->input('items', []);
            if (! is_array($items)) {
                return;
            }

            $productIds = collect($items)->pluck('product_id')->filter()->unique()->values()->all();
            $products = \App\Models\Product::query()
                ->whereIn('id', $productIds)
                ->get(['id', 'sku', 'stock_physical', 'stock_reserved'])
                ->keyBy('id');

            foreach ($items as $idx => $item) {
                $product = $products->get((int) ($item['product_id'] ?? 0));
                if (! $product) {
                    continue;
                }

                $physical = (int) ($item['physical_qty'] ?? 0);
                $diff = $physical - $product->stock_physical;
                $reason = trim((string) ($item['reason'] ?? ''));

                if ($diff !== 0 && $reason === '') {
                    $validator->errors()->add(
                        "items.{$idx}.reason",
                        "Alasan wajib diisi untuk {$product->sku} karena ada selisih ({$diff})."
                    );
                }

                if ($physical < $product->stock_reserved) {
                    $validator->errors()->add(
                        "items.{$idx}.physical_qty",
                        "Fisik {$product->sku} tidak boleh kurang dari stok dipesan ({$product->stock_reserved})."
                    );
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'opname_date.required' => 'Tanggal opname wajib diisi.',
            'items.required' => 'Minimal satu produk harus diperiksa.',
            'items.*.physical_qty.required' => 'Qty fisik wajib diisi.',
            'items.*.physical_qty.min' => 'Qty fisik tidak boleh negatif.',
        ];
    }
}
