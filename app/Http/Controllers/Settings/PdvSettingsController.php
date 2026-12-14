<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePdvSettingsRequest;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\Partner;
use App\Models\PdvScale;
use App\Models\SalesChannel;
use App\Services\Platform\PdvSettingService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PdvSettingsController extends Controller
{
    public function index(PdvSettingService $pdvSettings): Response
    {
        return Inertia::render('Settings/Pdv/Index', [
            'settings' => $pdvSettings->all(),
            'partners' => Partner::query()->where('is_client', true)->orderBy('name')->limit(100)->get(['id', 'name']),
            'chartOfAccounts' => ChartOfAccount::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'name', 'type']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'salesChannels' => SalesChannel::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'scales' => PdvScale::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'nfceBranches' => Branch::query()
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'nfce_emission_enabled'])
                ->map(fn (Branch $branch) => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'nfce_emission_enabled' => (bool) $branch->nfce_emission_enabled,
                ])
                ->all(),
        ]);
    }

    public function update(UpdatePdvSettingsRequest $request, PdvSettingService $pdvSettings): RedirectResponse
    {
        $pdvSettings->sync($request->validated());

        return back()->with('success', 'Configurações do PDV salvas.');
    }
}
