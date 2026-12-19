<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReassignStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'cs_id' => ['nullable', 'integer', 'exists:users,id'],
            'operator_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
