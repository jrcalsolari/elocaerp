<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Http\Requests\Field\UpdateFieldModulesRequest;
use App\Services\Field\FieldLicenseService;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobileSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FieldModuleSettingsController extends Controller
{
    public function index(FieldModuleRegistry $modules, FieldLicenseService $licenses, TenantSettingService $settings): Response
    {
        $this->authorize('field.settings.manage');

        return Inertia::render('Field/Settings/Modules', [
            'catalog' => array_values(FieldModuleRegistry::catalog()),
            'enabled' => $modules->all(),
            'maxTechnicianLicenses' => $licenses->maxLicenses(),
            'activeLicenses' => $licenses->activeCount(),
            'masterMaxTechnicianLicenses' => $licenses->masterMaxLicenses(),
            'mobileSettings' => FieldMobileSettings::forPanel($settings),
        ]);
    }

    public function update(UpdateFieldModulesRequest $request, FieldModuleRegistry $modules, TenantSettingService $settings): RedirectResponse
    {
        $this->authorize('field.settings.manage');

        $modules->sync($request->validated('modules'));

        if ($request->filled('max_technician_licenses')) {
            $settings->set(FieldLicenseService::SETTING_MAX_LICENSES, (int) $request->input('max_technician_licenses'));
        }

        FieldMobileSettings::syncFromPanel($settings, $request->only([
            'check_in_radius_m',
            'enforce_completion_checklist',
            'allow_reorder_agenda',
            'allow_out_of_order_start',
            'allow_photo_gallery',
        ]));

        return back()->with('success', 'Módulos de campo atualizados.');
    }
}
