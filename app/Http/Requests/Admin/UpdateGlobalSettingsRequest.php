<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGlobalSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'wholesale_hpp_limit' => ['sometimes', 'numeric', 'min:0'],
            'wholesale_tiers' => ['sometimes', 'array', 'min:1'],
            'wholesale_tiers.*.tier' => ['required_with:wholesale_tiers', 'integer', 'min:1'],
            'wholesale_tiers.*.label' => ['required_with:wholesale_tiers', 'string', 'max:50'],
            'wholesale_tiers.*.min_qty' => ['required_with:wholesale_tiers', 'integer', 'min:1'],
            'wholesale_tiers.*.max_qty' => ['nullable', 'integer', 'min:1'],
            'wholesale_tiers.*.display_qty' => ['required_with:wholesale_tiers', 'string', 'max:60'],
            'wholesale_tiers.*.divisor' => ['required_with:wholesale_tiers', 'numeric', 'min:1'],
            'wholesale_tiers.*.rounding' => ['required_with:wholesale_tiers', Rule::in(['nearest', 'ceil'])],
            'wholesale_tiers.*.is_default' => ['required_with:wholesale_tiers', 'boolean'],
            'monitor_days_limit' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'ready_before_minutes' => ['sometimes', 'integer', 'min:5', 'max:360'],
            'return_lost_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'return_provisional_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'daily_return_alert_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'cpc_spike_alert_pct' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'low_stock_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'warehouse_can_see_profit' => ['sometimes', 'boolean'],
        ];
    }
}
