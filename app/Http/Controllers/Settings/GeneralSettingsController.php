<?php

namespace App\Http\Controllers\Settings;

use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateGeneralSettingsRequest;
use App\Models\Branch;
use App\Models\DocumentSequence;
use App\Models\FiscalNumberSequence;
use App\Services\Fiscal\FiscalSettingService;
use App\Services\Organization\CompanyFaviconService;
use App\Services\Organization\CompanyLogoService;
use App\Services\Organization\TenantMailSettingService;
use App\Services\Organization\TenantNotificationSettingService;
use App\Services\Organization\TenantSettingService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GeneralSettingsController extends Controller
{
    public function index(
        TenantSettingService $tenantSettings,
        FiscalSettingService $fiscalSettings,
        CompanyLogoService $companyLogo,
        CompanyFaviconService $companyFavicon,
        TenantMailSettingService $mailSettings,
        TenantNotificationSettingService $notificationSettings,
    ): Response {
        $rentalAssetSelection = $tenantSettings->rentalAssetSelection();
        $logisticsServiceOrder = $tenantSettings->logisticsServiceOrderSettings();
        $rentalBilling = $tenantSettings->rentalBillingSettings();

        return Inertia::render('Settings/General/Index', [
            'settings' => [
                'company_name' => (string) $tenantSettings->get('company_name', config('app.name')),
                'company_logo_url' => $companyLogo->printSrc() ?? $companyLogo->url(),
                'company_favicon_url' => $companyFavicon->url(),
                'timezone' => $tenantSettings->timezone(),
                'rental_asset_selection_enabled' => $rentalAssetSelection['enabled'],
                'rental_asset_selection_required' => $rentalAssetSelection['required'],
                'shipment_service_order_mode' => $logisticsServiceOrder['shipment_mode'],
                'shipment_service_order_grouping' => $logisticsServiceOrder['shipment_grouping'],
                'rental_return_service_order_mode' => $logisticsServiceOrder['rental_return_mode'],
                'rental_return_service_order_grouping' => $logisticsServiceOrder['rental_return_grouping'],
                'rental_billing_period_model' => $rentalBilling['period_model'],
                'rental_renewal_mode' => $rentalBilling['renewal_mode'],
            ],
            'mailSettings' => $mailSettings->all(),
            'notificationSettings' => $notificationSettings->all(),
            'fiscalSettings' => $fiscalSettings->all(),
            'documentSequences' => DocumentSequence::query()
                ->with('branch:id,name')
                ->orderBy('document_type')
                ->orderBy('branch_id')
                ->get(),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'fiscal_environment']),
            'fiscalNumberSequences' => FiscalNumberSequence::query()
                ->with('branch:id,name,fiscal_environment')
                ->orderBy('branch_id')
                ->orderBy('type')
                ->orderBy('series')
                ->get(),
            'fiscalDocumentTypes' => collect([
                FiscalDocumentType::Nfe,
                FiscalDocumentType::Nfce,
                FiscalDocumentType::Nfse,
            ])->map(fn (FiscalDocumentType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
            ])->values()->all(),
            'documentTypes' => collect(CommercialDocumentType::cases())
                ->map(fn (CommercialDocumentType $type) => [
                    'value' => $type->value,
                    'label' => $type->label(),
                ])
                ->values()
                ->all(),
        ]);
    }

    public function update(
        UpdateGeneralSettingsRequest $request,
        TenantSettingService $tenantSettings,
        FiscalSettingService $fiscalSettings,
        TenantMailSettingService $mailSettings,
        TenantNotificationSettingService $notificationSettings,
    ): RedirectResponse {
        $validated = $request->validated();

        if ($request->has('company_name')) {
            $tenantSettings->set('company_name', trim((string) ($validated['company_name'] ?? '')));
        }

        if ($request->filled('timezone')) {
            $tenantSettings->set(TenantSettingService::TIMEZONE, $validated['timezone']);
        }

        if ($request->has('rental_asset_selection_enabled') || $request->has('rental_asset_selection_required')) {
            $tenantSettings->syncRentalAssetSelection([
                'enabled' => $request->boolean('rental_asset_selection_enabled'),
                'required' => $request->boolean('rental_asset_selection_required'),
            ]);
        }

        if ($request->has('shipment_service_order_mode')
            || $request->has('shipment_service_order_grouping')
            || $request->has('rental_return_service_order_mode')
            || $request->has('rental_return_service_order_grouping')) {
            $tenantSettings->syncLogisticsServiceOrderSettings([
                'shipment_mode' => $validated['shipment_service_order_mode'] ?? null,
                'shipment_grouping' => $validated['shipment_service_order_grouping'] ?? null,
                'rental_return_mode' => $validated['rental_return_service_order_mode'] ?? null,
                'rental_return_grouping' => $validated['rental_return_service_order_grouping'] ?? null,
            ]);
        }

        if ($request->filled('rental_billing_period_model') || $request->filled('rental_renewal_mode')) {
            $tenantSettings->syncRentalBillingSettings(array_filter([
                'period_model' => $validated['rental_billing_period_model'] ?? null,
                'renewal_mode' => $validated['rental_renewal_mode'] ?? null,
            ], fn ($value) => $value !== null));
        }

        if ($request->has('auto_emit_sale_nfe_mode') || $request->has('auto_emit_service_order_nfse_mode')) {
            $fiscalSettings->sync($validated);
        }

        if ($request->has('smtp_host') || $request->has('smtp_port') || $request->has('smtp_username') || $request->has('smtp_user')) {
            $mailSettings->sync($validated);
        }

        if ($request->has('notification_channels')) {
            $notificationSettings->sync($validated);
        }

        return back()->with('success', 'Configurações salvas.');
    }
}
