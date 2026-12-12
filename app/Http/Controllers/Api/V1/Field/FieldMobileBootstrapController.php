<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Enums\EntityType;
use App\Http\Controllers\Controller;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Field\FieldRoutingQuotaService;
use App\Services\Field\FieldTechnicianResolver;
use App\Services\Organization\CompanyLogoService;
use App\Services\Organization\TenantSettingService;
use App\Services\Status\StatusService;
use App\Support\Field\FieldMobilePolicy;
use App\Support\Field\FieldMobileSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileBootstrapController extends Controller
{
    public function __invoke(
        Request $request,
        TenantSettingService $tenantSettings,
        CompanyLogoService $logo,
        FieldModuleRegistry $modules,
        StatusService $statuses,
        FieldTechnicianResolver $technicians,
        FieldRoutingQuotaService $routingQuota,
    ): JsonResponse {
        $this->authorize('field.visits.view');

        $technician = $technicians->forUser($request->user());

        $sharedStatuses = $statuses->sharedCatalogs();

        $moduleFlags = [];
        foreach (array_keys(FieldModuleRegistry::catalog()) as $key) {
            $moduleFlags[$key] = $modules->isEnabled($key);
        }

        return response()->json([
            'company_name' => (string) $tenantSettings->get('company_name', config('app.name')),
            'logo_url' => $logo->url(),
            'theme' => [
                'primary' => '#0850F2',
                'header' => '#0850F2',
                'manager_header' => '#0A1A44',
            ],
            'modules' => $moduleFlags,
            'mobile_settings' => FieldMobileSettings::forBootstrap($tenantSettings),
            'mobile_policy' => FieldMobilePolicy::forTechnician($tenantSettings, $technician),
            'routing_usage' => $routingQuota->usage(),
            'status_catalogs' => [
                'field_visit' => ($sharedStatuses[EntityType::FieldVisit->value] ?? [])['labels'] ?? [],
                'field_pending' => ($sharedStatuses[EntityType::FieldPending->value] ?? [])['labels'] ?? [],
                'field_expense' => ($sharedStatuses[EntityType::FieldExpense->value] ?? [])['labels'] ?? [],
            ],
        ]);
    }
}
