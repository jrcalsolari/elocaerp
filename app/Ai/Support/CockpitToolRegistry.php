<?php

namespace App\Ai\Support;

use App\Ai\Catalog\DatabaseSchemaCatalog;
use App\Ai\Support\ErpDataQuery\BusinessQueryService;
use App\Ai\Support\ErpDataQuery\ErpDataQueryCatalog;
use App\Ai\Support\ErpDataQuery\ErpDataQueryRunner;
use App\Ai\Support\Files\UploadedFileReader;
use App\Ai\Support\Knowledge\ErpKnowledgeBase;
use App\Ai\Tools\Cockpit\DelegateToScreenAgentTool;
use App\Ai\Tools\Cockpit\ExportErpDataTool;
use App\Ai\Tools\Cockpit\GetBillingSummaryTool;
use App\Ai\Tools\Cockpit\GetCockpitDrilldownTool;
use App\Ai\Tools\Cockpit\GetCockpitTabMetricsTool;
use App\Ai\Tools\Cockpit\GetCommercialPipelineTool;
use App\Ai\Tools\Cockpit\GetCurrentContextTool;
use App\Ai\Tools\Cockpit\GetErpSchemaTool;
use App\Ai\Tools\Cockpit\GetFinancialSummaryTool;
use App\Ai\Tools\Cockpit\GetFirstSaleTool;
use App\Ai\Tools\Cockpit\GetOperationSummaryTool;
use App\Ai\Tools\Cockpit\GetRentalsSummaryTool;
use App\Ai\Tools\Cockpit\GetSalesSummaryTool;
use App\Ai\Tools\Cockpit\GetServiceOrderSummaryTool;
use App\Ai\Tools\Cockpit\GetStockSummaryTool;
use App\Ai\Tools\Cockpit\GetTenantSettingsTool;
use App\Ai\Tools\Cockpit\GetTicketStatsTool;
use App\Ai\Tools\Cockpit\GetTodayAgendaTool;
use App\Ai\Tools\Cockpit\GetTopSellingProductsTool;
use App\Ai\Tools\Cockpit\ImportUploadedFileTool;
use App\Ai\Tools\Cockpit\ListCockpitDrilldownScopesTool;
use App\Ai\Tools\Cockpit\ListCockpitToolsTool;
use App\Ai\Tools\Cockpit\ListReportsTool;
use App\Ai\Tools\Cockpit\ListScreenAgentsTool;
use App\Ai\Tools\Cockpit\OpenErpScreenTool;
use App\Ai\Tools\Cockpit\QueryBusinessDataTool;
use App\Ai\Tools\Cockpit\QueryCommercialDocumentsTool;
use App\Ai\Tools\Cockpit\QueryErpDataTool;
use App\Ai\Tools\Cockpit\QueryFinancialTitlesTool;
use App\Ai\Tools\Cockpit\QuerySaleProductsTool;
use App\Ai\Tools\Cockpit\ReadUploadedFileTool;
use App\Ai\Tools\Cockpit\ResolveRelativeDateTool;
use App\Ai\Tools\Cockpit\RunReportTool;
use App\Ai\Tools\Cockpit\SearchErpKnowledgeTool;
use App\Ai\Tools\Field\OptimizeFieldRoutesTool;
use App\Ai\Tools\Field\PreviewRouteImpactTool;
use App\Ai\Tools\Field\QueryFieldVisitsTool;
use App\Ai\Tools\QueryProductsTool;
use App\Models\AiConversation;
use App\Models\User;
use App\Reports\ReportRunner;
use App\Services\Ai\CockpitIndicatorService;
use App\Services\Ai\ConversationCompactor;
use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\CockpitTabRegistry;
use App\Services\Platform\DataImportService;
use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModules;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Contracts\Tool;

class CockpitToolRegistry
{
    /**
     * Ferramenta de métricas → módulos da empresa que a justificam (basta um). Ausente = sempre disponível.
     *
     * @var array<class-string<Tool>, list<string>>
     */
    private const TOOL_MODULES = [
        GetFinancialSummaryTool::class => [CompanyModuleCatalog::MODULE_FINANCIAL],
        QueryFinancialTitlesTool::class => [CompanyModuleCatalog::MODULE_FINANCIAL],
        QueryCommercialDocumentsTool::class => [CompanyModuleCatalog::MODULE_SALES, CompanyModuleCatalog::MODULE_RENTALS, CompanyModuleCatalog::MODULE_SERVICE_ORDERS, CompanyModuleCatalog::MODULE_TICKETS, CompanyModuleCatalog::MODULE_PURCHASES],
        QuerySaleProductsTool::class => [CompanyModuleCatalog::MODULE_SALES],
        GetTopSellingProductsTool::class => [CompanyModuleCatalog::MODULE_SALES],
        GetFirstSaleTool::class => [CompanyModuleCatalog::MODULE_SALES],
        GetCommercialPipelineTool::class => [CompanyModuleCatalog::MODULE_SALES, CompanyModuleCatalog::MODULE_RENTALS],
        GetSalesSummaryTool::class => [CompanyModuleCatalog::MODULE_SALES],
        GetRentalsSummaryTool::class => [CompanyModuleCatalog::MODULE_RENTALS],
        GetServiceOrderSummaryTool::class => [CompanyModuleCatalog::MODULE_SERVICE_ORDERS],
        GetOperationSummaryTool::class => [CompanyModuleCatalog::MODULE_RENTALS],
        GetStockSummaryTool::class => [CompanyModuleCatalog::MODULE_STOCK],
        GetTicketStatsTool::class => [CompanyModuleCatalog::MODULE_TICKETS],
        GetBillingSummaryTool::class => [CompanyModuleCatalog::MODULE_RENTALS],
        QueryFieldVisitsTool::class => [CompanyModuleCatalog::MODULE_FIELD],
        OptimizeFieldRoutesTool::class => [CompanyModuleCatalog::MODULE_FIELD],
        PreviewRouteImpactTool::class => [CompanyModuleCatalog::MODULE_FIELD],
    ];

    public function __construct(
        private readonly ScreenAgentRegistry $screenAgents,
    ) {}

    /**
     * @return array<int, class-string<Tool>>
     */
    public function toolClasses(): array
    {
        return [
            ListCockpitToolsTool::class,
            ListScreenAgentsTool::class,
            DelegateToScreenAgentTool::class,
            ListCockpitDrilldownScopesTool::class,
            GetCurrentContextTool::class,
            ResolveRelativeDateTool::class,
            GetTenantSettingsTool::class,
            GetTodayAgendaTool::class,
            GetCockpitTabMetricsTool::class,
            GetCockpitDrilldownTool::class,
            QueryBusinessDataTool::class,
            SearchErpKnowledgeTool::class,
            ExportErpDataTool::class,
            OpenErpScreenTool::class,
            GetErpSchemaTool::class,
            QueryErpDataTool::class,
            GetFinancialSummaryTool::class,
            QueryFinancialTitlesTool::class,
            QueryCommercialDocumentsTool::class,
            QuerySaleProductsTool::class,
            QueryProductsTool::class,
            GetTopSellingProductsTool::class,
            GetFirstSaleTool::class,
            GetCommercialPipelineTool::class,
            GetSalesSummaryTool::class,
            GetRentalsSummaryTool::class,
            GetServiceOrderSummaryTool::class,
            QueryFieldVisitsTool::class,
            OptimizeFieldRoutesTool::class,
            PreviewRouteImpactTool::class,
            GetOperationSummaryTool::class,
            GetStockSummaryTool::class,
            GetTicketStatsTool::class,
            GetBillingSummaryTool::class,
            ListReportsTool::class,
            RunReportTool::class,
        ];
    }

    /**
     * @return array<int, array{name: string, description: string, parameters: array<int, array<string, mixed>>}>
     */
    public function catalog(): array
    {
        $schema = new JsonSchemaTypeFactory;

        return array_values(array_map(
            fn (Tool $tool) => $this->describeTool($tool, $schema),
            $this->catalogInstances(),
        ));
    }

    /**
     * Ferramentas de consulta do cockpit para cargos de automação (sem voz).
     *
     * @return array<int, Tool>
     */
    public function instancesForAutomation(AiAssistantContext $context): array
    {
        return $this->cockpitMetricTools($context);
    }

    /**
     * Tools disponíveis na sessão de voz (com delegação a agentes de tela).
     *
     * @return array<int, Tool>
     */
    public function instancesForVoice(
        User $user,
        AiConversation $conversation,
        ConversationCompactor $compactor,
    ): array {
        return [
            ...$this->cockpitMetricTools(new AiAssistantContext(route: 'cockpit.index')),
            new ListScreenAgentsTool($this->screenAgents),
            new DelegateToScreenAgentTool(
                $this->screenAgents,
                app(ScreenAgentRunner::class),
                $user,
                $conversation,
                $compactor,
            ),
            ...$this->fileTools(AiAssistantContext::fromArray($conversation->context ?? ['route' => 'cockpit.index'])),
        ];
    }

    /**
     * Tools dos arquivos enviados na conversa (leitura e importação com confirmação).
     *
     * @return list<Tool>
     */
    private function fileTools(AiAssistantContext $context): array
    {
        return [
            new ReadUploadedFileTool($context, app(UploadedFileReader::class)),
            new ImportUploadedFileTool($context, app(UploadedFileReader::class), app(DataImportService::class)),
        ];
    }

    /**
     * @return array<int, Tool>
     */
    private function catalogInstances(): array
    {
        return [
            ...$this->cockpitMetricTools(new AiAssistantContext(route: 'cockpit.index')),
            new ListScreenAgentsTool($this->screenAgents),
            new DelegateToScreenAgentTool(
                $this->screenAgents,
                app(ScreenAgentRunner::class),
            ),
        ];
    }

    /**
     * @return array<int, Tool>
     */
    private function cockpitMetricTools(AiAssistantContext $context): array
    {
        return array_values(array_filter(
            $this->allCockpitMetricTools($context),
            fn (Tool $tool) => CompanyModules::has(self::TOOL_MODULES[$tool::class] ?? []),
        ));
    }

    /**
     * @return array<int, Tool>
     */
    private function allCockpitMetricTools(AiAssistantContext $context): array
    {
        return [
            new ListCockpitToolsTool($this),
            new ListCockpitDrilldownScopesTool(app(CockpitDrilldownService::class)),
            new GetCurrentContextTool(app(CockpitContextResolver::class)),
            new ResolveRelativeDateTool(app(CockpitContextResolver::class), app(CockpitIndicatorService::class)),
            new GetTenantSettingsTool,
            new GetTodayAgendaTool(app(CockpitIndicatorService::class)),
            new GetCockpitTabMetricsTool(app(CockpitIndicatorService::class), app(CockpitTabRegistry::class)),
            new GetCockpitDrilldownTool(app(CockpitIndicatorService::class)),
            new QueryBusinessDataTool(app(BusinessQueryService::class)),
            new SearchErpKnowledgeTool(app(ErpKnowledgeBase::class)),
            app(ExportErpDataTool::class),
            app(OpenErpScreenTool::class),
            new GetErpSchemaTool(app(DatabaseSchemaCatalog::class), app(ErpDataQueryCatalog::class)),
            new QueryErpDataTool(app(ErpDataQueryRunner::class)),
            new GetFinancialSummaryTool(app(CockpitIndicatorService::class)),
            new QueryFinancialTitlesTool(app(CockpitIndicatorService::class)),
            new QueryCommercialDocumentsTool(app(CockpitIndicatorService::class)),
            new QuerySaleProductsTool(app(CockpitIndicatorService::class)),
            new QueryProductsTool($context),
            new GetTopSellingProductsTool(app(CockpitIndicatorService::class)),
            new GetFirstSaleTool(app(CockpitIndicatorService::class)),
            new GetCommercialPipelineTool(app(CockpitIndicatorService::class)),
            new GetSalesSummaryTool(app(CockpitIndicatorService::class)),
            new GetRentalsSummaryTool(app(CockpitIndicatorService::class)),
            new GetServiceOrderSummaryTool(app(CockpitIndicatorService::class)),
            new GetOperationSummaryTool(app(CockpitIndicatorService::class)),
            new GetStockSummaryTool(app(CockpitIndicatorService::class)),
            new GetTicketStatsTool(app(CockpitIndicatorService::class)),
            new GetBillingSummaryTool(app(CockpitIndicatorService::class)),
            new ListReportsTool,
            new RunReportTool(app(ReportRunner::class)),
        ];
    }

    /**
     * @return array{name: string, description: string, parameters: array<int, array<string, mixed>>}
     */
    private function describeTool(Tool $tool, JsonSchemaTypeFactory $schema): array
    {
        $parameters = [];

        foreach ($tool->schema($schema) as $name => $type) {
            $definition = $type->toArray();
            $parameters[] = [
                'name' => $name,
                'type' => $definition['type'] ?? null,
                'required' => (bool) ($definition['required'] ?? false),
                'description' => $definition['description'] ?? null,
            ];
        }

        if ($parameters === []) {
            $parameters[] = [
                'name' => null,
                'type' => null,
                'required' => false,
                'description' => CockpitToolDocs::NO_PARAMS,
            ];
        }

        return [
            'name' => class_basename($tool),
            'description' => (string) $tool->description(),
            'parameters' => $parameters,
        ];
    }
}
