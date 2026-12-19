<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReconcileUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'platform' => ['required', 'in:shopee,tiktok_shop'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'platform.required' => 'Pilih platform marketplace terlebih dahulu.',
            'platform.in' => 'Platform harus Shopee atau TikTok Shop.',
            'file.required' => 'Pilih berkas CSV atau XLSX terlebih dahulu.',
            'file.mimes' => 'Format berkas harus CSV atau XLSX.',
            'file.max' => 'Ukuran berkas maksimal 10 MB.',
        ];
    }
}
