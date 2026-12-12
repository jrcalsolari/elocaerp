<?php

namespace App\Services\Organization;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Authorization\DefaultModuleRolesService;
use App\Services\Fiscal\CertificateA1Service;
use App\Support\Authorization\SystemRoles;
use App\Support\Onboarding\CompanyModuleCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompanyOnboardingService
{
    /**
     * @var list<string>
     */
    public const PROMO_TOUR_ROUTES = [
        'construtor.index',
        'automation.agents.index',
        'platform.activation.index',
    ];

    public function __construct(
        private readonly TenantSettingService $settings,
        private readonly BranchService $branchService,
        private readonly TenantFinancialMinimumBootstrap $financialBootstrap,
    ) {}

    public function isMenuRestricted(): bool
    {
        return $this->settings->get(CompanyModuleCatalog::COMPANY_MODULES) !== null;
    }

    /**
     * @return list<string>|null
     */
    public function enabledModules(): ?array
    {
        $value = $this->settings->get(CompanyModuleCatalog::COMPANY_MODULES);

        if ($value === null) {
            return null;
        }

        if (! is_array($value)) {
            return [];
        }

        return CompanyModuleCatalog::expandEnabledModules(
            array_values(array_intersect(CompanyModuleCatalog::allModuleKeys(), $value)),
        );
    }

    public function onboardingStatus(): ?string
    {
        $status = $this->settings->get(CompanyModuleCatalog::ONBOARDING_STATUS);

        return is_string($status) ? $status : null;
    }

    public function onboardingStep(): string
    {
        $step = $this->settings->get(CompanyModuleCatalog::ONBOARDING_STEP, 'branch');

        return is_string($step) && $step !== '' ? $step : 'branch';
    }

    public function promoIndex(): int
    {
        $index = (int) $this->settings->get(CompanyModuleCatalog::ONBOARDING_PROMO_INDEX, 0);
        $max = count(self::PROMO_TOUR_ROUTES);

        return max(0, min($max, $index));
    }

    public function promoRouteAt(int $index): ?string
    {
        return self::PROMO_TOUR_ROUTES[$index] ?? null;
    }

    public function advancePromoCard(): bool
    {
        $next = $this->promoIndex() + 1;
        $this->settings->set(CompanyModuleCatalog::ONBOARDING_PROMO_INDEX, $next);

        if ($next >= count(self::PROMO_TOUR_ROUTES)) {
            $this->completeOnboarding();

            return true;
        }

        return false;
    }

    /**
     * Administrador que entra numa empresa já configurada ainda não viu a apresentação dos recursos de IA:
     * recebe só a etapa de apresentações (mesma ordem e mesma obrigatoriedade), com progresso próprio.
     */
    public function needsMemberIntro(?User $user): bool
    {
        /** O master (equipe da plataforma) entra em qualquer empresa: não é administrador novo dela. */
        if ($user === null || $user->isMaster() || $this->isOnboardingPending() || ! $this->userCanManageOnboarding($user)) {
            return false;
        }

        $member = $this->member($user);

        return $member !== null && $member->intro_tour_completed_at === null;
    }

    /**
     * Etapa de apresentações que vale para o usuário: a da empresa (configuração inicial) ou a dele.
     *
     * @return array{active: bool, index: int, member_intro: bool}
     */
    public function promoStateFor(?User $user): array
    {
        if ($this->needsMemberIntro($user)) {
            return ['active' => true, 'index' => max(0, min(count(self::PROMO_TOUR_ROUTES), (int) $this->member($user)->intro_tour_index)), 'member_intro' => true];
        }

        return ['active' => $this->onboardingStep() === 'promo', 'index' => $this->promoIndex(), 'member_intro' => false];
    }

    /**
     * Avança uma apresentação para o usuário. Devolve true quando as três foram concluídas.
     */
    public function advancePromoFor(User $user): bool
    {
        if ($this->needsMemberIntro($user)) {
            $member = $this->member($user);
            $next = (int) $member->intro_tour_index + 1;
            $done = $next >= count(self::PROMO_TOUR_ROUTES);
            $member->forceFill(['intro_tour_index' => $next, 'intro_tour_completed_at' => $done ? now() : null])->save();

            return $done;
        }

        $completed = $this->advancePromoCard();

        if ($completed) {
            $this->markMemberIntroCompleted($user);
        }

        return $completed;
    }

    /**
     * Quem fez a configuração inicial já passou pelas apresentações: não as vê de novo como administrador novo.
     */
    public function markMemberIntroCompleted(User $user): void
    {
        $member = $this->member($user);

        if ($member !== null && $member->intro_tour_completed_at === null) {
            $member->forceFill(['intro_tour_index' => count(self::PROMO_TOUR_ROUTES), 'intro_tour_completed_at' => now()])->save();
        }
    }

    private function member(User $user): ?TenantMember
    {
        return TenantMember::query()->find($user->getKey());
    }

    private function enterOnboardingStep(string $step): void
    {
        if ($step === 'promo' && $this->onboardingStep() !== 'promo') {
            $this->settings->set(CompanyModuleCatalog::ONBOARDING_PROMO_INDEX, 0);
        }

        $this->settings->set(CompanyModuleCatalog::ONBOARDING_STEP, $step);
    }

    public function isOnboardingPending(): bool
    {
        return $this->onboardingStatus() === CompanyModuleCatalog::STATUS_PENDING;
    }

    public function shouldShowWizard(User $user): bool
    {
        if (! $this->isOnboardingPending()) {
            return false;
        }

        return $this->userCanManageOnboarding($user);
    }

    public function shouldShowPendingNotice(User $user): bool
    {
        if (! $this->isOnboardingPending()) {
            return false;
        }

        return ! $this->userCanManageOnboarding($user);
    }

    public function userCanManageOnboarding(User $user): bool
    {
        if ($user->isMaster()) {
            return true;
        }

        return SystemRoles::memberHasFullAccess($user->tenantMember());
    }

    public function mainBranch(): ?Branch
    {
        return Branch::query()->where('is_main', true)->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createMainBranch(array $payload, Tenant $tenant): Branch
    {
        if ($this->mainBranch() !== null) {
            throw ValidationException::withMessages([
                'branch' => 'A filial principal já foi configurada.',
            ]);
        }

        $regime = (string) ($payload['business_regime'] ?? '');

        return DB::transaction(function () use ($payload, $tenant, $regime) {
            $branchData = $this->mapBranchPayload($payload, $tenant, $regime, true);

            $branch = $this->branchService->create($branchData);

            $this->settings->set(CompanyModuleCatalog::ONBOARDING_STEP, 'intents');

            return $branch;
        });
    }

    /**
     * @param  list<string>  $modules
     */
    public function syncModules(array $modules): void
    {
        $normalized = array_values(array_unique(array_intersect(
            CompanyModuleCatalog::allModuleKeys(),
            $modules,
        )));

        $this->settings->set(CompanyModuleCatalog::COMPANY_MODULES, $normalized);
        app(DefaultModuleRolesService::class)->ensureForModules($normalized);

        if (CompanyModuleCatalog::needsFinancialBootstrap($normalized)) {
            $this->financialBootstrap->ensure();
        }

        $nextStep = 'promo';

        if (CompanyModuleCatalog::needsWarehouse($normalized) && ! $this->hasWarehouse()) {
            $nextStep = 'warehouse';
        } elseif (CompanyModuleCatalog::needsFiscalSetup($normalized)) {
            $nextStep = 'fiscal';
        }

        $this->enterOnboardingStep($nextStep);
    }

    public function createPrimaryWarehouse(string $name): Warehouse
    {
        $branch = $this->mainBranch();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'warehouse' => 'Configure a filial principal antes do depósito.',
            ]);
        }

        $warehouse = Warehouse::query()->where('branch_id', $branch->id)->first()
            ?? Warehouse::query()->where('code', 'DEP01')->first();

        if ($warehouse === null) {
            $warehouse = Warehouse::query()->create([
                'branch_id' => $branch->id,
                'code' => 'DEP01',
                'name' => $name !== '' ? $name : 'Depósito principal',
                'active' => true,
            ]);
        } else {
            $updates = ['branch_id' => $branch->id];

            if ($name !== '') {
                $updates['name'] = $name;
            }

            $warehouse->update($updates);
        }

        $modules = $this->enabledModules() ?? [];
        $nextStep = CompanyModuleCatalog::needsFiscalSetup($modules) ? 'fiscal' : 'promo';
        $this->enterOnboardingStep($nextStep);

        return $warehouse;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateFiscalBranchSettings(array $payload): Branch
    {
        $branch = $this->mainBranch();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch' => 'Configure a filial principal antes das notas fiscais.',
            ]);
        }

        $updates = [];

        if (array_key_exists('municipal_registration', $payload)) {
            $updates['municipal_registration'] = $payload['municipal_registration'] ?: null;
        }

        if (array_key_exists('csc', $payload)) {
            $updates['csc'] = $payload['csc'] ?: null;
        }

        if (array_key_exists('csc_id', $payload)) {
            $updates['csc_id'] = $payload['csc_id'] ?: null;
        }

        if ($updates !== []) {
            $branch->update($updates);
        }

        $this->enterOnboardingStep('promo');

        return $branch->fresh();
    }

    public function skipFiscalSetup(): void
    {
        if ($this->mainBranch() === null) {
            throw ValidationException::withMessages([
                'branch' => 'Configure a filial principal antes de continuar.',
            ]);
        }

        $this->enterOnboardingStep('promo');
    }

    public function deferAfterBranch(string $step): void
    {
        if ($this->mainBranch() === null) {
            throw ValidationException::withMessages([
                'branch' => 'Grave a filial principal antes de continuar depois.',
            ]);
        }

        $this->settings->set(CompanyModuleCatalog::ONBOARDING_STEP, $step);
    }

    public function completeOnboarding(): void
    {
        $this->settings->set(CompanyModuleCatalog::ONBOARDING_STATUS, CompanyModuleCatalog::STATUS_COMPLETED);
        $this->settings->set(CompanyModuleCatalog::ONBOARDING_STEP, 'done');
        $this->settings->set(CompanyModuleCatalog::ONBOARDING_PROMO_INDEX, count(self::PROMO_TOUR_ROUTES));
    }

    /**
     * @param  list<string>  $requested
     * @return array{modules: list<string>, steps: list<string>}
     */
    public function planModuleEnablement(array $requested): array
    {
        $current = $this->enabledModules() ?? CompanyModuleCatalog::allModuleKeys();
        $merged = array_values(array_unique(array_merge($current, $requested)));
        $merged = CompanyModuleCatalog::expandEnabledModules($merged);

        $steps = [];

        if (CompanyModuleCatalog::needsWarehouse($merged) && ! $this->hasWarehouse()) {
            $steps[] = 'warehouse';
        }

        $needsFiscal = CompanyModuleCatalog::needsFiscalSetup(
            array_values(array_diff($merged, $current)),
        ) || (
            CompanyModuleCatalog::needsFiscalSetup($merged)
            && in_array('nfse', $requested, true)
            && blank($this->mainBranch()?->municipal_registration)
        );

        if ($needsFiscal && CompanyModuleCatalog::needsFiscalSetup($merged)) {
            $branch = $this->mainBranch();
            if ($branch !== null && ! app(CertificateA1Service::class)->hasCertificate($branch)) {
                $steps[] = 'fiscal';
            }
        }

        if (CompanyModuleCatalog::needsFinancialBootstrap($merged)) {
            $this->financialBootstrap->ensure();
        }

        return [
            'modules' => $merged,
            'steps' => $steps,
        ];
    }

    /**
     * @param  list<string>  $modules
     */
    public function disableModules(array $modules): void
    {
        if (! $this->isMenuRestricted()) {
            $this->initializeModulesFromFullMenu();
        }

        $current = $this->enabledModules() ?? [];
        $remaining = array_values(array_diff($current, $modules));

        $this->settings->set(CompanyModuleCatalog::COMPANY_MODULES, $remaining);
    }

    /**
     * @param  list<string>  $modules
     */
    public function setModules(array $modules): void
    {
        $normalized = CompanyModuleCatalog::expandEnabledModules(
            array_values(array_intersect(CompanyModuleCatalog::allModuleKeys(), $modules)),
        );

        $this->settings->set(CompanyModuleCatalog::COMPANY_MODULES, $normalized);
        app(DefaultModuleRolesService::class)->ensureForModules($normalized);

        if (CompanyModuleCatalog::needsFinancialBootstrap($normalized)) {
            $this->financialBootstrap->ensure();
        }
    }

    public function initializeModulesFromFullMenu(): void
    {
        $this->settings->set(
            CompanyModuleCatalog::COMPANY_MODULES,
            CompanyModuleCatalog::allModuleKeys(),
        );
    }

    public function initializePendingTenant(): void
    {
        $this->settings->set(CompanyModuleCatalog::ONBOARDING_STATUS, CompanyModuleCatalog::STATUS_PENDING);
        $this->settings->set(CompanyModuleCatalog::ONBOARDING_STEP, 'branch');
        $this->settings->set(CompanyModuleCatalog::COMPANY_MODULES, []);
    }

    public function hasWarehouse(): bool
    {
        return Warehouse::query()->exists();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function mapBranchPayload(array $payload, Tenant $tenant, string $regime, bool $isMain): array
    {
        [$crt, $taxRegime] = $this->mapBusinessRegime($regime);

        $stateRegistration = ($payload['state_registration_exempt'] ?? false)
            ? 'ISENTO'
            : ($payload['state_registration'] ?? null);

        $address = is_array($payload['address'] ?? null) ? $payload['address'] : [];

        if ($address === [] && is_array($tenant->address)) {
            $address = $tenant->address;
        }

        return [
            'name' => $payload['name'] ?? $tenant->name,
            'trade_name' => $payload['trade_name'] ?? $tenant->trade_name,
            'document' => $payload['document'] ?? $tenant->document,
            'document_digits' => $tenant->document_digits,
            'email' => $payload['email'] ?? $tenant->email,
            'phone' => $payload['phone'] ?? $tenant->phone,
            'is_main' => $isMain,
            'active' => true,
            'address' => $address,
            'crt' => $crt,
            'tax_regime' => $taxRegime,
            'state_registration' => $stateRegistration,
            'ibge_code' => $address['ibge_code'] ?? null,
            'fiscal_environment' => 'homologation',
            'rental_billing_mode' => 'invoice_and_nfse',
        ];
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function mapBusinessRegime(string $regime): array
    {
        return match ($regime) {
            'simples_nacional' => [1, 'simples_nacional'],
            'lucro_real' => [3, 'lucro_real'],
            'lucro_presumido' => [3, 'lucro_presumido'],
            default => throw ValidationException::withMessages([
                'business_regime' => 'Selecione o regime tributário da empresa.',
            ]),
        };
    }
}
