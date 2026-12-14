<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGeneralSettingsRequest extends FormRequest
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
            'company_name' => ['nullable', 'string', 'max:160'],
            'timezone' => ['nullable', 'timezone'],
            'rental_asset_selection_enabled' => ['boolean'],
            'rental_asset_selection_required' => ['boolean'],
            'shipment_service_order_mode' => ['nullable', 'in:off,manual,auto'],
            'shipment_service_order_grouping' => ['nullable', 'in:all,per_equipment'],
            'rental_return_service_order_mode' => ['nullable', 'in:off,manual,auto'],
            'rental_return_service_order_grouping' => ['nullable', 'in:all,per_equipment'],
            'rental_billing_period_model' => ['nullable', 'in:contract,shipment_return'],
            'rental_renewal_mode' => ['nullable', 'in:extend,addendum'],
            'auto_emit_sale_nfe_mode' => ['nullable', 'in:0,1'],
            'auto_emit_service_order_nfse_mode' => ['nullable', 'in:0,1'],
            'smtp_host' => ['nullable', 'string', 'max:255'],
            'smtp_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_user' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_encryption' => ['nullable', 'in:tls,ssl,none'],
            'smtp_from_address' => ['nullable', 'email', 'max:255'],
            'smtp_from_name' => ['nullable', 'string', 'max:160'],
            'notification_channels' => ['nullable', 'array'],
            'notification_channels.*.in_app' => ['nullable', 'boolean'],
            'notification_channels.*.email' => ['nullable', 'boolean'],
        ];
    }
}
