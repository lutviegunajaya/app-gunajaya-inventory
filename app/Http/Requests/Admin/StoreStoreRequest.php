<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'unique:stores,name'],
            'platform' => ['required', Rule::in(['shopee', 'tiktok_shop', 'other'])],
            'cs_id' => ['nullable', 'integer', 'exists:users,id'],
            'operator_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
