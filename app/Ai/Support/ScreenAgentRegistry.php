<?php

namespace App\Ai\Support;

use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ActivationFiscalScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ActivationScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\AutomationStudioScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\BranchScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\CashFlowScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ChartOfAccountScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\CockpitOverviewScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\CommercialDocumentScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ContractTemplateScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\CostCenterScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\CustomFieldScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\DreScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\FinancialAccountScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\FinancialTitleScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\FiscalInterstateRateScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\FiscalRejectionScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\FormRequiredFieldScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\LookupScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\NcmScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\OperationNatureScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\PartnerScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\PaymentMethodScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\PdvRegisterScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\PdvScaleScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\PdvSettingsScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\PriceTableScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ProductLabelScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ProductScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ProductUnitScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ReportHubScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ServiceActivityScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\ServiceScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\SettlementScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\SpecScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\StatusDefinitionScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\TaxGroupScreenAgentDefinition;
use App\Ai\Support\ScreenAgents\WarehouseScreenAgentDefinition;
use App\Enums\FinancialTitleType;
use App\Support\Onboarding\CompanyModuleCatalog as M;
use App\Support\Onboarding\CompanyModules;
use InvalidArgumentException;

class ScreenAgentRegistry
{
    /**
     * Agente de tela → módulos da empresa que o justificam (basta um). Ausente = sempre disponível.
     *
     * @var array<string, list<string>>
     */
    private const AGENT_MODULES = [
        'activation.fiscal' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'services' => [M::MODULE_SERVICE_ORDERS, M::MODULE_RENTALS, M::MODULE_TICKETS, M::MODULE_FIELD],
        'service-activities' => [M::MODULE_NFSE],
        'price-tables' => [M::MODULE_SALES, M::MODULE_RENTALS],
        'warehouses' => [M::MODULE_STOCK],
        'chart-of-accounts' => [M::MODULE_FINANCIAL],
        'cost-centers' => [M::MODULE_FINANCIAL],
        'financial-accounts' => [M::MODULE_FINANCIAL],
        'financial-titles-receivable' => [M::MODULE_FINANCIAL],
        'financial-titles-payable' => [M::MODULE_FINANCIAL],
        'financial-settlements' => [M::MODULE_FINANCIAL],
        'financial-cash-flow' => [M::MODULE_FINANCIAL],
        'financial-dre' => [M::MODULE_FINANCIAL],
        'pdv-registers' => [M::MODULE_SALES],
        'pdv-scales' => [M::MODULE_SALES],
        'pdv-settings' => [M::MODULE_SALES],
        'tax-groups' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'ncms' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'operation-natures' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'interstate-rates' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'fiscal-nfe-rejection' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'contract-templates' => [M::MODULE_RENTALS],
        'commercial-documents' => [M::MODULE_RENTALS, M::MODULE_SALES, M::MODULE_SERVICE_ORDERS, M::MODULE_PURCHASES, M::MODULE_TICKETS, M::MODULE_STOCK],
        'sales-channels' => [M::MODULE_SALES, M::MODULE_RENTALS],
        'field-activity-types' => [M::MODULE_FIELD],
        'field-skills' => [M::MODULE_FIELD],
        'field-teams' => [M::MODULE_FIELD],
        'field-recurrences' => [M::MODULE_FIELD],
        'sla-policies' => [M::MODULE_TICKETS, M::MODULE_FIELD],
        'field-visits' => [M::MODULE_FIELD],
        'field-pendings' => [M::MODULE_FIELD],
        'fiscal-documents' => [M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE],
        'equipments' => [M::MODULE_RENTALS, M::MODULE_STOCK, M::MODULE_FIELD],
        'stock-movements' => [M::MODULE_STOCK],
        'stock-transfers' => [M::MODULE_STOCK],
        'stock-balances' => [M::MODULE_STOCK],
        'field-absences' => [M::MODULE_FIELD],
        'field-expenses' => [M::MODULE_FIELD],
        'field-form-templates' => [M::MODULE_FIELD],
        'field-territories' => [M::MODULE_FIELD],
        'field-public-links' => [M::MODULE_FIELD],
        'billing-cycles' => [M::MODULE_RENTALS],
        'bank-slips' => [M::MODULE_FINANCIAL],
    ];

    /**
     * Agentes que não entram no catálogo de delegação da GIA (o do Cockpit em texto repetiria a própria GIA).
     */
    private const NOT_DELEGABLE = ['cockpit-overview'];

    /** @var array<string, ScreenAgentDefinition> */
    private array $definitions;

    public function __construct()
    {
        $this->definitions = [
            'automation-studio' => new AutomationStudioScreenAgentDefinition,
            'report-hub' => new ReportHubScreenAgentDefinition,
            'cockpit-overview' => new CockpitOverviewScreenAgentDefinition,
            'activation' => new ActivationScreenAgentDefinition,
            'activation.fiscal' => new ActivationFiscalScreenAgentDefinition,
            'partners' => new PartnerScreenAgentDefinition,
            'product-labels' => new ProductLabelScreenAgentDefinition,
            'products' => new ProductScreenAgentDefinition,
            'services' => new ServiceScreenAgentDefinition,
            'service-activities' => new ServiceActivityScreenAgentDefinition,
            'product-units' => new ProductUnitScreenAgentDefinition,
            'price-tables' => new PriceTableScreenAgentDefinition,
            'branches' => new BranchScreenAgentDefinition,
            'warehouses' => new WarehouseScreenAgentDefinition,
            'chart-of-accounts' => new ChartOfAccountScreenAgentDefinition,
            'cost-centers' => new CostCenterScreenAgentDefinition,
            'payment-methods' => new PaymentMethodScreenAgentDefinition,
            'financial-accounts' => new FinancialAccountScreenAgentDefinition,
            'financial-titles-receivable' => new FinancialTitleScreenAgentDefinition(
                'financial-titles-receivable',
                FinancialTitleType::Receivable,
            ),
            'financial-titles-payable' => new FinancialTitleScreenAgentDefinition(
                'financial-titles-payable',
                FinancialTitleType::Payable,
            ),
            'financial-settlements' => new SettlementScreenAgentDefinition,
            'financial-cash-flow' => new CashFlowScreenAgentDefinition,
            'financial-dre' => new DreScreenAgentDefinition,
            'pdv-registers' => new PdvRegisterScreenAgentDefinition,
            'pdv-scales' => new PdvScaleScreenAgentDefinition,
            'statuses' => new StatusDefinitionScreenAgentDefinition,
            'custom-fields' => new CustomFieldScreenAgentDefinition,
            'pdv-settings' => new PdvSettingsScreenAgentDefinition,
            'form-required-fields' => new FormRequiredFieldScreenAgentDefinition,
            'tax-groups' => new TaxGroupScreenAgentDefinition,
            'ncms' => new NcmScreenAgentDefinition,
            'operation-natures' => new OperationNatureScreenAgentDefinition,
            'interstate-rates' => new FiscalInterstateRateScreenAgentDefinition,
            'fiscal-nfe-rejection' => new FiscalRejectionScreenAgentDefinition,
            'contract-templates' => new ContractTemplateScreenAgentDefinition,
            'commercial-documents' => new CommercialDocumentScreenAgentDefinition,
            'contact-types' => new LookupScreenAgentDefinition('contact-types'),
            'address-types' => new LookupScreenAgentDefinition('address-types'),
            'partner-origins' => new LookupScreenAgentDefinition('partner-origins'),
            'partner-classifications' => new LookupScreenAgentDefinition('partner-classifications'),
            'sales-channels' => new LookupScreenAgentDefinition('sales-channels'),
        ];

        foreach (app(EntitySpecCatalog::class)->all() as $key => $spec) {
            $this->definitions[$key] = new SpecScreenAgentDefinition($spec);
        }
    }

    /**
     * @return array<string, ScreenAgentDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    public function get(string $key): ScreenAgentDefinition
    {
        if (! isset($this->definitions[$key])) {
            throw new InvalidArgumentException("Agente de tela desconhecido: {$key}");
        }

        return $this->definitions[$key];
    }

    /**
     * O agente de tela atende algum módulo contratado pela empresa atual?
     */
    public function isAvailableForCompany(string $key): bool
    {
        return CompanyModules::has(self::AGENT_MODULES[$key] ?? []);
    }

    /**
     * Igual a {@see get()}, mas recusa agentes de módulos não contratados (delegação pelo Copilot).
     */
    public function getForCompany(string $key): ScreenAgentDefinition
    {
        if (! $this->isAvailableForCompany($key)) {
            throw new InvalidArgumentException("Agente de tela indisponível para os módulos da empresa: {$key}");
        }

        return $this->get($key);
    }

    /**
     * Catálogo para o Copilot: só agentes dos módulos contratados pela empresa.
     *
     * @return array<int, array{key: string, label: string, description: string}>
     */
    public function catalog(): array
    {
        return collect($this->definitions)
            ->filter(fn (ScreenAgentDefinition $definition, string $key) => $this->isAvailableForCompany($key)
                && ! in_array($key, self::NOT_DELEGABLE, true))
            ->map(fn (ScreenAgentDefinition $definition) => [
                'key' => $definition->key(),
                'label' => $definition->label(),
                'description' => (string) $definition->description(),
            ])
            ->values()
            ->all();
    }

    /**
     * Resumo do agente da tela para o painel do copiloto (rótulo + sugestões de pedidos prontos).
     *
     * @return array{key: string, label: string, suggestions: list<string>}|null
     */
    public function summaryForContext(AiAssistantContext $context): ?array
    {
        $key = $context->screenAgentKey();

        if (! isset($this->definitions[$key]) || ! $this->isAvailableForCompany($key)) {
            return null;
        }

        $definition = $this->definitions[$key];

        return [
            'key' => $definition->key(),
            'label' => $definition->label(),
            'suggestions' => $definition instanceof ProvidesScreenSuggestions
                ? array_values($definition->suggestions($context))
                : [],
        ];
    }
}
