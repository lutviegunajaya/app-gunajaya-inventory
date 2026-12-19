<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCourierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'official_name' => ['required', 'string', 'max:100'],
            'aliases' => ['nullable', 'array'],
            'aliases.*' => ['string', 'max:100'],
            'pickup_sessions' => ['nullable', 'array'],
            'pickup_sessions.*' => ['string', Rule::in(['12:00', '16:00'])],
            'ready_before_minutes' => ['required', 'integer', 'min:0', 'max:360'],
        ];
    }
}
