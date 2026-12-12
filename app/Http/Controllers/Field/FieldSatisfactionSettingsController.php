<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldSatisfactionSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldSatisfactionSettingsController extends Controller
{
    public function index(TenantSettingService $settings): Response
    {
        $this->authorize('field.settings.manage');

        return Inertia::render('Field/Settings/Satisfaction', [
            'settings' => FieldSatisfactionSettings::forTenant($settings),
        ]);
    }

    public function update(Request $request, TenantSettingService $settings): RedirectResponse
    {
        $this->authorize('field.settings.manage');

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'auto_email_on_visit_completed' => ['required', 'boolean'],
            'auto_email_visit_report' => ['required', 'boolean'],
        ]);

        $settings->set(FieldSatisfactionSettings::SETTING_KEY, $validated);

        return back()->with('success', 'Satisfação pós-visita atualizada.');
    }
}
