<?php

namespace App\Http\Requests\Ads;

use Illuminate\Foundation\Http\FormRequest;

class StoreAdCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user || ! in_array($user->role, ['admin', 'operator_iklan'], true)) {
            return false;
        }

        if ($user->role === 'operator_iklan' && $this->store_id) {
            $assignedIds = \Illuminate\Support\Facades\DB::table('user_stores')
                ->where('user_id', $user->id)
                ->where('role_context', 'operator_iklan')
                ->pluck('store_id')
                ->all();

            return in_array((int) $this->store_id, $assignedIds, true);
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'ad_date' => ['required', 'date', 'before_or_equal:today'],
            'spend' => ['required', 'numeric', 'min:0'],
            'clicks' => ['nullable', 'integer', 'min:0'],
            'ad_orders' => ['nullable', 'integer', 'min:0'],
            'marketplace_reported_gmv' => ['nullable', 'numeric', 'min:0'],
            'daily_budget_cap' => ['nullable', 'numeric', 'min:0'],
            'confirm_overwrite' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'ad_date.before_or_equal' => 'Tanggal iklan tidak boleh di masa depan.',
            'spend.min' => 'Spend tidak boleh bernilai negatif.',
        ];
    }
}
