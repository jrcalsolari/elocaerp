<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePdvSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'default_consumer_partner_id' => ['nullable', 'exists:partners,id'],
            'sale_chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'sale_return_chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'opening_chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'supply_chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'withdrawal_chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'surplus_chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'shortage_chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'closing_chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
            'default_sales_channel_id' => ['nullable', 'exists:sales_channels,id'],
            'default_scale_id' => ['nullable', 'exists:pdv_scales,id'],
            'auto_post_opening_to_financial' => ['boolean'],
            'require_salesperson' => ['boolean'],
            'require_partner' => ['boolean'],
            'emit_nfce_mode' => ['nullable', 'in:0,1'],
            'receipt_footer_text' => ['nullable', 'string', 'max:500'],
        ];
    }
}
