<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateCompanyModulesRequest;
use App\Services\Fiscal\CertificateA1Service;
use App\Services\Organization\CompanyOnboardingService;
use App\Support\Onboarding\CompanyModuleCatalog;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CompanyModulesController extends Controller
{
    public function index(CompanyOnboardingService $onboarding, CertificateA1Service $certificates): Response
    {
        if (! $onboarding->isMenuRestricted()) {
            $onboarding->initializeModulesFromFullMenu();
        }

        $branch = $onboarding->mainBranch();
        $enabled = $onboarding->enabledModules() ?? [];

        return Inertia::render('Settings/CompanyModules/Index', [
            'catalog' => CompanyModuleCatalog::intentCards(),
            'enabledModules' => $enabled,
            'hasWarehouse' => $onboarding->hasWarehouse(),
            'certificateConfigured' => $branch !== null && $certificates->hasCertificate($branch),
            'mainBranchId' => $branch?->id,
            'municipalRegistration' => $branch?->municipal_registration,
        ]);
    }

    public function update(
        UpdateCompanyModulesRequest $request,
        CompanyOnboardingService $onboarding,
    ): RedirectResponse {
        if (! $onboarding->userCanManageOnboarding($request->user())) {
            abort(403);
        }

        if ($onboarding->mainBranch() === null) {
            return redirect()->back()->with('error', 'Configure a filial principal antes de ativar funções.');
        }

        $validated = $request->validated();
        $modules = CompanyModuleCatalog::expandEnabledModules($validated['modules']);

        $plan = $onboarding->planModuleEnablement(
            array_values(array_diff($modules, $onboarding->enabledModules() ?? [])),
        );

        if (($validated['warehouse_name'] ?? null) && ! $onboarding->hasWarehouse()) {
            $onboarding->createPrimaryWarehouse((string) $validated['warehouse_name']);
        }

        if (
            array_key_exists('municipal_registration', $validated)
            || array_key_exists('csc', $validated)
            || array_key_exists('csc_id', $validated)
        ) {
            $onboarding->updateFiscalBranchSettings([
                'municipal_registration' => $validated['municipal_registration'] ?? null,
                'csc' => $validated['csc'] ?? null,
                'csc_id' => $validated['csc_id'] ?? null,
            ]);
        }

        $onboarding->setModules($modules);

        return redirect()->back()->with('success', 'Funcionalidades da empresa atualizadas.');
    }
}
