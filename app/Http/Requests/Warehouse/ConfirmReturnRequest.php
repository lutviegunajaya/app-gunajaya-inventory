<?php

namespace App\Http\Requests\Warehouse;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'gudang'], true);
    }

    public function rules(): array
    {
        return [
            'condition' => ['required', Rule::in(['sellable', 'unsellable', 'lost'])],
        ];
    }
}
