<?php

namespace App\Http\Requests\Warehouse;

use Illuminate\Foundation\Http\FormRequest;

class InspectReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'gudang'], true);
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:partial,sellable,unsellable,lost'],
            'action' => ['required', 'in:confirm,draft'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'items.*.qty_returned' => ['required', 'integer', 'min:0'],
            'items.*.condition' => ['required', 'in:sellable,unsellable'],
            'evidences' => ['nullable', 'array'],
            'evidences.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:10240'],
            'existing_evidences' => ['nullable', 'array'],
            'existing_evidences.*' => ['string', 'max:500'],
        ];
    }
}
