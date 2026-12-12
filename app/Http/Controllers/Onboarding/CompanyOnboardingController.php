<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Onboarding\StoreOnboardingBranchRequest;
use App\Http\Requests\Onboarding\SyncOnboardingModulesRequest;
use App\Models\Tenant;
use App\Services\Organization\CompanyOnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyOnboardingController extends Controller
{
    public function storeBranch(
        StoreOnboardingBranchRequest $request,
        CompanyOnboardingService $onboarding,
    ): RedirectResponse {
        $this->ensureManager($request, $onboarding);

        if (! $onboarding->isOnboardingPending()) {
            return redirect()->back()->with('error', 'A configuração inicial já foi concluída.');
        }

        $tenant = Tenant::query()->findOrFail((string) tenant('id'));

        $onboarding->createMainBranch($request->validated(), $tenant);

        return redirect()->back()->with('success', 'Filial principal configurada.');
    }

    public function syncModules(
        SyncOnboardingModulesRequest $request,
        CompanyOnboardingService $onboarding,
    ): RedirectResponse {
        $this->ensureManager($request, $onboarding);

        if ($onboarding->mainBranch() === null) {
            throw ValidationException::withMessages([
                'branch' => 'Configure a filial principal antes de escolher o que vai usar.',
            ]);
        }

        $modules = $request->validated('modules');
        $onboarding->syncModules($modules);

        return redirect()->back();
    }

    public function storeWarehouse(Request $request, CompanyOnboardingService $onboarding): RedirectResponse
    {
        $this->ensureManager($request, $onboarding);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $onboarding->createPrimaryWarehouse($validated['name']);

        return redirect()->back();
    }

    public function storeFiscal(Request $request, CompanyOnboardingService $onboarding): RedirectResponse
    {
        $this->ensureManager($request, $onboarding);

        $validated = $request->validate([
            'municipal_registration' => ['nullable', 'string', 'max:30'],
            'csc' => ['nullable', 'string', 'max:100'],
            'csc_id' => ['nullable', 'string', 'max:10'],
        ]);

        $onboarding->updateFiscalBranchSettings($validated);

        return redirect()->back();
    }

    public function skipFiscal(Request $request, CompanyOnboardingService $onboarding): RedirectResponse
    {
        $this->ensureManager($request, $onboarding);

        $onboarding->skipFiscalSetup();

        return redirect()->back();
    }

    public function defer(Request $request, CompanyOnboardingService $onboarding): RedirectResponse
    {
        $this->ensureManager($request, $onboarding);

        if ($onboarding->onboardingStep() === 'promo') {
            throw ValidationException::withMessages([
                'step' => 'Conclua as três apresentações obrigatórias antes de sair.',
            ]);
        }

        $validated = $request->validate([
            'step' => ['required', 'string', 'max:40'],
        ]);

        $onboarding->deferAfterBranch($validated['step']);

        $request->session()->put('onboarding.wizard_dismissed', true);

        return redirect()->back();
    }

    public function complete(Request $request, CompanyOnboardingService $onboarding): RedirectResponse
    {
        $this->ensureManager($request, $onboarding);

        if ($onboarding->mainBranch() === null) {
            throw ValidationException::withMessages([
                'branch' => 'Configure a filial principal para concluir.',
            ]);
        }

        $onboarding->completeOnboarding();

        $request->session()->forget('onboarding.wizard_dismissed');

        return redirect()->route('cockpit.index')->with('success', 'Sua empresa está pronta para começar.');
    }

    public function explorePromo(Request $request, CompanyOnboardingService $onboarding): RedirectResponse
    {
        $this->ensureManager($request, $onboarding);

        $promo = $onboarding->promoStateFor($request->user());

        if (! $promo['active']) {
            return redirect()->back()->with('error', 'Esta etapa não está disponível agora.');
        }

        $validated = $request->validate([
            'route' => ['required', 'string', Rule::in(CompanyOnboardingService::PROMO_TOUR_ROUTES)],
        ]);

        $expected = $onboarding->promoRouteAt($promo['index']);

        if ($validated['route'] !== $expected) {
            throw ValidationException::withMessages([
                'route' => 'Siga a ordem sugerida do assistente de primeiros passos.',
            ]);
        }

        return redirect()->back()->with('pending_product_tour', $validated['route']);
    }

    public function completePromoTour(Request $request, CompanyOnboardingService $onboarding): RedirectResponse
    {
        $this->ensureManager($request, $onboarding);

        $promo = $onboarding->promoStateFor($request->user());

        if (! $promo['active']) {
            return redirect()->back();
        }

        $validated = $request->validate([
            'route' => ['required', 'string', Rule::in(CompanyOnboardingService::PROMO_TOUR_ROUTES)],
        ]);

        $expected = $onboarding->promoRouteAt($promo['index']);

        if ($validated['route'] !== $expected) {
            throw ValidationException::withMessages([
                'route' => 'Conclua a apresentação na ordem indicada.',
            ]);
        }

        $completed = $onboarding->advancePromoFor($request->user());

        if ($completed) {
            $request->session()->forget('onboarding.wizard_dismissed');

            return redirect()->back()->with('success', $promo['member_intro'] ? 'Tudo pronto. Bom trabalho!' : 'Sua empresa está pronta para começar.');
        }

        return redirect()->back();
    }

    public function skipPromo(Request $request, CompanyOnboardingService $onboarding): RedirectResponse
    {
        $this->ensureManager($request, $onboarding);

        abort(403, 'As apresentações do ecossistema são obrigatórias para concluir a configuração inicial.');
    }

    private function ensureManager(Request $request, CompanyOnboardingService $onboarding): void
    {
        $user = $request->user();

        if ($user === null || ! $onboarding->userCanManageOnboarding($user)) {
            abort(403);
        }
    }
}
