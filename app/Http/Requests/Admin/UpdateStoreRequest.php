<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $storeId = $this->route('store')?->id;

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('stores', 'name')->ignore($storeId)],
            'platform' => ['required', Rule::in(['shopee', 'tiktok_shop', 'other'])],
            'cs_id' => ['nullable', 'integer', 'exists:users,id'],
            'operator_id' => ['nullable', 'integer', 'exists:users,id'],
            'allow_reassign' => ['sometimes', 'boolean'],
        ];
    }
}
