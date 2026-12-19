<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePrintSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'printer_name' => ['required', 'string', 'max:120'],
            'document_type' => ['required', 'string', 'max:80'],
            'document_label' => ['required', 'string', 'max:120'],
            'paper_size' => ['required', 'string', 'max:60'],
            'orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'station' => ['required', 'string', 'max:80'],
            'status' => ['sometimes', Rule::in(['connected', 'offline'])],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
