<?php

namespace App\Http\Requests\Warehouse;

use Illuminate\Foundation\Http\FormRequest;

class CompletePackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'gudang'], true);
    }

    public function rules(): array
    {
        return [
            'no_resi' => ['nullable', 'string', 'max:100'],
        ];
    }
}
