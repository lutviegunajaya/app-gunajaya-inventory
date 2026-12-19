<?php

namespace App\Http\Requests\CS;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'cs'], true);
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'has_marketplace_tag' => ['boolean'],
            'shipping_bearer' => ['required', Rule::in(['marketplace', 'seller'])],
            'return_shipping_cost' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
