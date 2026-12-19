<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFeeSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'marketplace_fixed_fee' => ['required', 'numeric', 'min:0'],
            'refund_fixed_fee_on_return' => ['required', 'boolean'],
            'packing_fee' => ['required', 'numeric', 'min:0'],
            'platform_fee_pct' => ['required', 'numeric', 'min:0', 'max:99.99'],
            'ad_benchmark_pct' => ['required', 'numeric', 'min:0', 'max:99.99'],
            'return_benchmark_pct' => ['required', 'numeric', 'min:0', 'max:99.99'],
            'target_margin_pct' => ['required', 'numeric', 'min:0', 'max:99.99'],
            'wholesale_hpp_limit' => ['nullable', 'numeric', 'min:0'],
            'effective_from' => ['nullable', 'date'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $sum = (float) $this->input('platform_fee_pct', 0)
                + (float) $this->input('ad_benchmark_pct', 0)
                + (float) $this->input('return_benchmark_pct', 0)
                + (float) $this->input('target_margin_pct', 0);

            if ($sum >= 100) {
                $validator->errors()->add(
                    'target_margin_pct',
                    'Total persentase platform, patokan iklan, patokan retur, dan target margin harus kurang dari 100%.'
                );
            }
        });
    }
}
