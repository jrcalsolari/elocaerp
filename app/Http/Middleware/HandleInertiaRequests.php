<?php

namespace App\Http\Middleware;

use App\Ai\Support\CockpitContextResolver;
use App\Authorization\PermissionCatalog;
use App\Models\ConstrutorPage;
use App\Models\Tenant;
use App\Services\Authorization\DefaultModuleRolesService;
use App\Services\Fiscal\FiscalEmissionReadinessService;
use App\Services\Organization\CompanyOnboardingService;
use App\Services\Status\StatusRecordPanel;
use App\Services\Status\StatusService;
use App\Support\Authorization\PermissionChecker;
use App\Support\Onboarding\CompanyModuleCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $broadcastEnabled = config('broadcasting.default') === 'pusher'
            && filled(config('broadcasting.connections.pusher.key'));

        return [
            ...parent::share($request),
            // Rota que gerou esta resposta. As abas guardam a página na aba da tela que a respondeu, não na aba da
            // URL visível: visitas com preserveUrl (recarga de outra aba, redirect) não podem trocar o conteúdo da aba ativa.
            'responseRoute' => Inertia::always(fn () => $request->route()?->getName()),
            'publicAssetBase' => rtrim($request->getSchemeAndHttpHost(), '/'),
            'tenancy' => [
                'tenantDomainSuffix' => (string) config('tenancy.tenant_domain_suffix', 'localhost'),
            ],
            'auth' => [
                'user' => $request->user() ? [
                    ...$request->user()->toArray(),
                    'is_master' => $request->user()->isMaster(),
                ] : null,
                'permissions' => $request->user()
                    ? PermissionChecker::permissionsForUser($request->user())
                    : [],
            ],
            'sidebarViewPermissions' => PermissionCatalog::sidebarViewPermissions(),
            ...$this->tenantOnboardingShare($request),
            'fiscalEmissionReadiness' => $this->fiscalEmissionReadinessShare($request),
            'realtime' => [
                'enabled' => $broadcastEnabled && $request->user() !== null,
                'tenantId' => tenancy()->initialized ? tenant('id') : null,
            ],
            'construtor' => [
                'allowedExternalHosts' => config('construtor.allowed_external_hosts', []),
            ],
            'construtorMenu' => $this->construtorMenu($request),
            'statusCatalogs' => $this->statusCatalogs(),
            // Painel de situação (transições + histórico) de um registro; só vem quando a tela pede (_status_entity/_status_record).
            'statusPanel' => Inertia::optional(fn () => $this->statusPanel($request)),
            'cockpitVoiceAgentName' => $this->cockpitVoiceAgentName($request),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'status' => $request->session()->get('status'),
                'relation_saved' => $request->session()->get('relation_saved'),
                'ofxResult' => $request->session()->get('ofxResult'),
                'importResult' => $request->session()->get('importResult'),
                'import_run' => $request->session()->get('import_run'),
                'workspace_modal' => $request->session()->get('workspace_modal'),
                'fiscal_event_print' => $request->session()->get('fiscal_event_print'),
                'sale_bill_result' => $request->session()->get('sale_bill_result'),
                'automation_agents_tab' => $request->session()->get('automation_agents_tab'),
                'automation_flow_id' => $request->session()->get('automation_flow_id'),
                'automation_flow_agent_id' => $request->session()->get('automation_flow_agent_id'),
                'inbound_webhook_secret' => $request->session()->get('inbound_webhook_secret'),
                'inbound_webhook_id' => $request->session()->get('inbound_webhook_id'),
                'inbound_webhook_test' => $request->session()->get('inbound_webhook_test'),
                'pending_product_tour' => $request->session()->pull('pending_product_tour'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tenantOnboardingShare(Request $request): array
    {
        if (! tenancy()->initialized || $request->user() === null) {
            return [
                'companyModules' => null,
                'onboarding' => null,
                'tenantProfile' => null,
            ];
        }

        $onboarding = app(CompanyOnboardingService::class);
        $tenant = Tenant::query()->find((string) tenant('id'));
        $branch = $onboarding->mainBranch();
        $promoState = $onboarding->promoStateFor($request->user());

        return [
            'companyModules' => [
                'restricted' => $onboarding->isMenuRestricted(),
                'enabled' => $onboarding->enabledModules(),
                'routeRules' => collect(CompanyModuleCatalog::routeRules())
                    ->map(fn (array $modules, string $prefix) => ['prefix' => $prefix, 'modules' => $modules])
                    ->values()
                    ->all(),
                'alwaysAllowedRoutes' => CompanyModuleCatalog::alwaysAllowedRoutes(),
            ],
            'onboarding' => [
                'status' => $onboarding->onboardingStatus(),
                'step' => $promoState['member_intro'] ? 'promo' : $onboarding->onboardingStep(),
                'memberIntro' => $promoState['member_intro'],
                'showWizard' => $promoState['member_intro'] || ($onboarding->shouldShowWizard($request->user())
                    && ! $request->session()->get('onboarding.wizard_dismissed', false)),
                'showPendingNotice' => $onboarding->shouldShowPendingNotice($request->user()),
                'catalog' => CompanyModuleCatalog::intentCards(),
                'moduleRoles' => collect(DefaultModuleRolesService::definitions())
                    ->map(fn (array $definition) => ['label' => $definition['label'], 'modules' => $definition['modules']])
                    ->values()
                    ->all(),
                'hasWarehouse' => $onboarding->hasWarehouse(),
                'mainBranchId' => $branch?->id,
                'promoIndex' => $promoState['index'],
                'promoRoutes' => CompanyOnboardingService::PROMO_TOUR_ROUTES,
            ],
            'tenantProfile' => $tenant ? [
                'name' => $tenant->name,
                'trade_name' => $tenant->trade_name,
                'document' => $tenant->document,
                'email' => $tenant->email,
                'phone' => $tenant->phone,
                'address' => $tenant->address,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fiscalEmissionReadinessShare(Request $request): ?array
    {
        if (! tenancy()->initialized || $request->user() === null) {
            return null;
        }

        $summary = app(FiscalEmissionReadinessService::class)->summaryForInertia();

        if ($summary === null || $summary['gaps'] === []) {
            return $summary;
        }

        $user = $request->user();

        $summary['can_configure'] = $user->can('settings.company-modules.update')
            || $user->can('branches.certificate');

        return $summary;
    }

    private function cockpitVoiceAgentName(Request $request): string
    {
        if ($request->user() === null || ! tenancy()->initialized) {
            return 'Gia';
        }

        return app(CockpitContextResolver::class)->agentName();
    }

    /**
     * @return array<string, mixed>
     */
    private function statusCatalogs(): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        return app(StatusService::class)->sharedCatalogs();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function statusPanel(Request $request): ?array
    {
        $entityType = (string) $request->input('_status_entity', '');
        $recordId = (string) $request->input('_status_record', '');

        if (! tenancy()->initialized || $entityType === '' || $recordId === '') {
            return null;
        }

        return app(StatusRecordPanel::class)->build($entityType, $recordId, $request->user());
    }

    /**
     * @return list<array{route: string, label: string, icon: string, slug: string}>
     */
    private function construtorMenu(Request $request): array
    {
        if (! $request->user()?->can('construtor.use') || ! tenancy()->initialized) {
            return [];
        }

        return ConstrutorPage::query()
            ->where('status', 'published')
            ->orderBy('menu_section')
            ->orderBy('menu_label')
            ->get()
            ->filter(function ($page) use ($request) {
                foreach ($page->required_permissions ?? ['construtor.use'] as $permission) {
                    if (! $request->user()->can($permission)) {
                        return false;
                    }
                }

                return true;
            })
            ->map(fn ($page) => [
                'route' => 'construtor.pages.show',
                'slug' => $page->slug,
                'label' => $page->menu_label ?: $page->name,
                'icon' => $page->icon ?: 'table',
                'section' => $page->menu_section,
            ])
            ->values()
            ->all();
    }
}
