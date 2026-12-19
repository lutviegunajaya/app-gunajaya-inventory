<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class CopyFeeSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'source_store_id' => ['required', 'integer', 'exists:stores,id'],
            'target_store_ids' => ['required', 'array', 'min:1'],
            'target_store_ids.*' => ['integer', 'exists:stores,id', 'different:source_store_id'],
        ];
    }
}
