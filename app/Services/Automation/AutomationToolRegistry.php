<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\Probes\ProbeRegistry;
use App\Ai\Catalog\PartnerFieldCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CockpitToolRegistry;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Support\ScreenAgentRunner;
use App\Ai\Tools\Automation\DelegateToScreenAgentForAutomationTool;
use App\Ai\Tools\Automation\GetAutomationTriggerContextTool;
use App\Ai\Tools\Automation\GetCatalogAgentFactsTool;
use App\Ai\Tools\Automation\GetCommercialDocumentPartiesTool;
use App\Ai\Tools\Automation\ListCustomerCommercialDocumentsTool;
use App\Ai\Tools\Automation\RunMonitoringChecksTool;
use App\Ai\Tools\Automation\SetCommercialDocumentPartyTool;
use App\Ai\Tools\GetPartnerProfileTool;
use App\Ai\Tools\LookupPartnersTool;
use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\User;
use Laravel\Ai\Contracts\Tool;

final class AutomationToolRegistry
{
    public function __construct(
        private readonly CockpitToolRegistry $cockpitTools,
        private readonly ScreenAgentRegistry $screenAgents,
        private readonly ScreenAgentRunner $screenAgentRunner,
        private readonly CommercialDocumentPartyAutomationService $commercialParties,
    ) {}

    /**
     * @return list<Tool>
     */
    public function toolsFor(
        User $user,
        Agent $workflowAgent,
        AgentAutonomy $autonomy,
        ?CommercialDocument $document = null,
        ?FinancialTitle $financialTitle = null,
        ?FiscalDocument $fiscalDocument = null,
        ?string $agentRunId = null,
    ): array {
        $context = new AiAssistantContext(route: 'automation.agent');

        $tools = [
            new GetCatalogAgentFactsTool(
                app(CatalogAgentFactsResolver::class),
                $workflowAgent,
                $document,
                $financialTitle,
                $fiscalDocument,
            ),
            new GetAutomationTriggerContextTool($document, $financialTitle, $fiscalDocument),
            new GetCommercialDocumentPartiesTool($this->commercialParties, $document),
            new ListCustomerCommercialDocumentsTool($this->commercialParties, $document),
            new LookupPartnersTool($context),
            new GetPartnerProfileTool($context, app(PartnerFieldCatalog::class)),
            ...$this->cockpitTools->instancesForAutomation($context),
            new RunMonitoringChecksTool(app(ProbeRegistry::class), app(AuditCheckRegistry::class), $document, $financialTitle, $fiscalDocument),
        ];

        if ($autonomy === AgentAutonomy::Observe) {
            return $tools;
        }

        $tools[] = new SetCommercialDocumentPartyTool($this->commercialParties, $document, $workflowAgent);
        $tools[] = new DelegateToScreenAgentForAutomationTool(
            $this->screenAgents,
            $this->screenAgentRunner,
            $user,
            $agentRunId,
        );

        return $tools;
    }
}
