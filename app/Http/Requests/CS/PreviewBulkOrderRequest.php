<?php

namespace App\Http\Requests\CS;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class PreviewBulkOrderRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:10240'],
            'auto_fill_suggested_price' => ['nullable', 'boolean'],
            'admin_override' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'store_id.required' => 'Toko wajib dipilih sebelum mengunggah file.',
            'file.required' => 'File CSV atau XLSX wajib dipilih.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ];
    }
}
