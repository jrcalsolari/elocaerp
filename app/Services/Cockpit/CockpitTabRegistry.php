<?php

namespace App\Services\Cockpit;

use App\Services\Cockpit\Contracts\CockpitTabInterface;
use App\Services\Cockpit\Tabs\AiUsageCockpitTab;
use App\Services\Cockpit\Tabs\CommercialCockpitTab;
use App\Services\Cockpit\Tabs\FieldCockpitTab;
use App\Services\Cockpit\Tabs\FinancialCockpitTab;
use App\Services\Cockpit\Tabs\FiscalCockpitTab;
use App\Services\Cockpit\Tabs\GeneralCockpitTab;
use App\Services\Cockpit\Tabs\OperationCockpitTab;
use App\Services\Cockpit\Tabs\PurchasesCockpitTab;
use App\Services\Cockpit\Tabs\RentalsCockpitTab;
use App\Services\Cockpit\Tabs\SalesCockpitTab;
use App\Services\Cockpit\Tabs\ServiceOrderCockpitTab;
use App\Services\Cockpit\Tabs\StockCockpitTab;
use App\Services\Cockpit\Tabs\TicketsCockpitTab;
use App\Services\Field\FieldLicenseService;
use App\Services\Organization\CompanyOnboardingService;
use App\Support\Onboarding\CompanyModuleCatalog;
use InvalidArgumentException;

class CockpitTabRegistry
{
    /** @var array<string, class-string<CockpitTabInterface>> */
    private array $map = [
        'geral' => GeneralCockpitTab::class,
        'comercial' => CommercialCockpitTab::class,
        'vendas' => SalesCockpitTab::class,
        'locacoes' => RentalsCockpitTab::class,
        'financeiro' => FinancialCockpitTab::class,
        'os' => ServiceOrderCockpitTab::class,
        'operacao' => OperationCockpitTab::class,
        'estoque' => StockCockpitTab::class,
        'compras' => PurchasesCockpitTab::class,
        'fiscal' => FiscalCockpitTab::class,
        'atendimentos' => TicketsCockpitTab::class,
        'campo' => FieldCockpitTab::class,
        'ia' => AiUsageCockpitTab::class,
    ];

    /**
     * Aba → módulos da empresa que a justificam (basta um). Ausente = sempre visível.
     *
     * @var array<string, list<string>>
     */
    public const TAB_MODULES = [
        'comercial' => [CompanyModuleCatalog::MODULE_SALES, CompanyModuleCatalog::MODULE_RENTALS],
        'vendas' => [CompanyModuleCatalog::MODULE_SALES],
        'locacoes' => [CompanyModuleCatalog::MODULE_RENTALS],
        'financeiro' => [CompanyModuleCatalog::MODULE_FINANCIAL],
        'os' => [CompanyModuleCatalog::MODULE_SERVICE_ORDERS],
        'operacao' => [CompanyModuleCatalog::MODULE_RENTALS],
        'estoque' => [CompanyModuleCatalog::MODULE_STOCK],
        'compras' => [CompanyModuleCatalog::MODULE_PURCHASES],
        'fiscal' => [CompanyModuleCatalog::MODULE_NFE, CompanyModuleCatalog::MODULE_NFCE, CompanyModuleCatalog::MODULE_NFSE],
        'atendimentos' => [CompanyModuleCatalog::MODULE_TICKETS],
        'campo' => [CompanyModuleCatalog::MODULE_FIELD],
    ];

    /**
     * @return array<int, array{id: string, label: string, icon: string}>
     */
    public function definitions(): array
    {
        return collect($this->map)
            ->keys()
            ->filter(fn (string $id) => $this->isTabAccessible($id))
            ->map(fn (string $id) => [
                'id' => $id,
                'label' => $this->resolve($id)->label(),
                'icon' => $this->resolve($id)->icon(),
            ])
            ->values()
            ->all();
    }

    public function has(string $tabId): bool
    {
        return isset($this->map[$tabId]);
    }

    public function isTabAccessible(string $tabId): bool
    {
        if (! $this->has($tabId)) {
            return false;
        }

        if ($tabId === 'campo' && ! app(FieldLicenseService::class)->isFieldLicensedForTenant()) {
            return false;
        }

        if ($tabId === 'ia' && ! auth()->user()?->can(AiUsageCockpitTab::PERMISSION)) {
            return false;
        }

        if (isset(self::TAB_MODULES[$tabId]) && tenancy()->initialized) {
            $enabled = app(CompanyOnboardingService::class)->enabledModules();

            if (! CompanyModuleCatalog::anyModuleEnabled($enabled, self::TAB_MODULES[$tabId])) {
                return false;
            }
        }

        return true;
    }

    public function resolve(string $tabId): CockpitTabInterface
    {
        if (! isset($this->map[$tabId])) {
            throw new InvalidArgumentException("Aba de cockpit desconhecida: {$tabId}");
        }

        return app($this->map[$tabId]);
    }

    /**
     * @return array{tabId: string, widgets: array<int, array<string, mixed>>, charts: array<int, array<string, mixed>>, loadedAt: string}
     */
    public function metrics(string $tabId): array
    {
        return app(CockpitModuleGate::class)->filterTabPayload($this->resolve($tabId)->metrics());
    }
}
