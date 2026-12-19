<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReconcileSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'platform' => ['required', 'in:shopee,tiktok_shop'],
            'filename' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'array'],
            'summary.total_rows' => ['required', 'integer', 'min:0'],
            'summary.matched_count' => ['required', 'integer', 'min:0'],
            'summary.mismatch_count' => ['required', 'integer', 'min:0'],
            'summary.held_return_count' => ['required', 'integer', 'min:0'],
            'summary.missing_in_app_count' => ['required', 'integer', 'min:0'],
            'summary.total_sales' => ['required', 'integer'],
            'summary.total_estimated_payout' => ['required', 'integer'],
            'summary.total_reported_payout' => ['required', 'integer'],
            'summary.total_diff' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_id' => ['nullable', 'integer'],
            'items.*.order_no' => ['required', 'string', 'max:100'],
            'items.*.store_label' => ['nullable', 'string', 'max:255'],
            'items.*.total_sales' => ['nullable', 'integer'],
            'items.*.estimated_payout' => ['nullable', 'integer'],
            'items.*.reported_payout' => ['required', 'integer'],
            'items.*.diff' => ['required', 'integer'],
            'items.*.status' => ['required', 'in:cocok,selisih,ditahan_retur,tidak_ada_di_aplikasi'],
        ];
    }
}
