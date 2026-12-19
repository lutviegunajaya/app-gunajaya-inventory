<?php

namespace App\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', 'string', Rule::in(['today', 'week', 'month', 'custom'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'cs_sort' => ['nullable', 'string', Rule::in(['profit', 'gmv'])],
            'ads_sort' => ['nullable', 'string', Rule::in(['profit', 'gmv'])],
            'format' => ['nullable', 'string', Rule::in(['csv', 'xlsx'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period.in' => 'Pilihan periode tidak valid.',
            'date_from.date' => 'Tanggal awal harus berupa tanggal yang valid.',
            'date_to.date' => 'Tanggal akhir harus berupa tanggal yang valid.',
            'date_to.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
            'format.in' => 'Format ekspor harus CSV atau XLSX.',
        ];
    }
}
