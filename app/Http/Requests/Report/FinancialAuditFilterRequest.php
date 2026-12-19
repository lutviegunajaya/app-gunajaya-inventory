<?php

namespace App\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinancialAuditFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'string', Rule::in(['keuangan', 'audit', 'retur', 'serah_terima_manual', 'peringatan'])],
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'audit_user_id' => ['nullable', 'string'],
            'audit_action' => ['nullable', 'string', 'max:100'],
            'audit_search' => ['nullable', 'string', 'max:100'],
            'format' => ['nullable', 'string', Rule::in(['csv', 'xlsx'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tab.in' => 'Tab laporan tidak dikenali.',
            'month.regex' => 'Format bulan harus YYYY-MM.',
            'date_from.date' => 'Tanggal awal harus berupa tanggal yang valid.',
            'date_to.date' => 'Tanggal akhir harus berupa tanggal yang valid.',
            'date_to.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
            'format.in' => 'Format ekspor harus CSV atau XLSX.',
        ];
    }
}
