<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldTechnician;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobilePolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldMobileCellphoneSettingsController extends Controller
{
    public function index(TenantSettingService $settings): Response
    {
        $this->authorize('field.settings.manage');

        return Inertia::render('Field/Settings/Cellphone', [
            'defaults' => FieldMobilePolicy::defaults(),
            'tenant_policy' => FieldMobilePolicy::forTenant($settings),
            'technicians' => FieldTechnician::query()
                ->with('partner:id,name')
                ->whereNull('archived_at')
                ->orderBy('id')
                ->get(['id', 'partner_id', 'mobile_policy']),
        ]);
    }

    public function updateTenant(Request $request, TenantSettingService $settings): RedirectResponse
    {
        $this->authorize('field.settings.manage');

        $validated = $request->validate([
            'tenant_policy' => ['required', 'array'],
        ]);

        FieldMobilePolicy::persistTenant($settings, $validated['tenant_policy']);

        return back()->with('success', 'Política mobile do tenant atualizada.');
    }

    public function updateTechnician(Request $request, FieldTechnician $fieldTechnician): RedirectResponse
    {
        $this->authorize('field.settings.manage');

        $validated = $request->validate([
            'mobile_policy' => ['nullable', 'array'],
        ]);

        $fieldTechnician->update([
            'mobile_policy' => $validated['mobile_policy'],
        ]);

        return back()->with('success', 'Política do técnico atualizada.');
    }
}
