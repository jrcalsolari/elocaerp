<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Ai\Agents\WorkflowAutomationAgent;
use App\Ai\Runtime\AgentKernel;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\User;
use App\Services\Automation\Agents\CatalogAgentsExecutor;
use App\Services\Automation\Agents\ConferenteAgentExecutor;
use App\Support\Automation\CatalogAgentSummaryGuard;
use App\Support\Automation\ObserveCatalogSweepPolicy;
use App\Support\Organization\LocationAccess;
use Illuminate\Support\Facades\Auth;

final class AutomationAgentExecutor
{
    public function __construct(
        private readonly ConferenteAgentExecutor $conferente,
        private readonly CatalogAgentsExecutor $catalogAgents,
        private readonly CatalogAgentFactsResolver $catalogFacts,
    ) {}

    /**
     * @return array{summary: string, steps: list<string>}
     */
    public function execute(
        Agent $agent,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle = null,
        ?User $actingUser = null,
        ?FiscalDocument $fiscalDocument = null,
        ?string $agentRunId = null,
    ): array {
        $facts = $this->catalogFacts->resolveForAgent($agent, $document, $financialTitle, $fiscalDocument);

        if (ObserveCatalogSweepPolicy::shouldBypassModel($agent, $facts, $document, $financialTitle, $fiscalDocument)) {
            return ObserveCatalogSweepPolicy::deliver($facts);
        }

        if (config('automation.use_legacy_catalog_executors', false) && filled($agent->catalog_key)) {
            if ($agent->catalog_key === 'conferente-vendas') {
                if ($document === null) {
                    return ['summary' => 'Conferente: nenhum documento no gatilho.', 'steps' => []];
                }

                $result = $this->conferente->execute($agent, $document);
            } else {
                $result = $this->catalogAgents->execute($agent, $document, false, $financialTitle, $fiscalDocument);
            }

            return [
                'summary' => $result['summary'],
                'steps' => $result['steps'],
            ];
        }

        $user = $actingUser ?? $this->resolveActingUser($agent);
        if ($user === null) {
            return [
                'summary' => 'Nenhum usuário de sistema para executar o agente.',
                'steps' => [],
            ];
        }

        $task = $this->buildTask($document, $financialTitle, $fiscalDocument);
        if ($facts !== null) {
            $task .= "\n\n## Fatos do sistema (obrigatório citar na resposta)\n".$facts->toPromptBlock();
        }

        $previousUser = Auth::user();
        Auth::setUser($user);

        try {
            $inner = new WorkflowAutomationAgent(
                $agent,
                $user,
                $document,
                $financialTitle,
                $fiscalDocument,
                $agentRunId,
            );

            /** Na fila o recorte de filiais fica desligado por padrão: o agente enxerga só as filiais de quem executa. */
            $response = AiUsageContext::scope([
                'source' => AiUsageSource::Automation,
                'screen_key' => 'automation',
                'automation_agent_id' => $agent->id,
                'automation_run_id' => $agentRunId,
            ], fn () => LocationAccess::runScopedAs($user, fn () => app(AgentKernel::class)->prompt($inner, $task, AgentKernel::ROLE_AUTOMATION, [
                'user_id' => $user->id,
            ])));

            $steps = $this->extractToolSteps($response);

            $summary = trim((string) $response->text);
            if ($summary === '' && $facts !== null && trim($facts->summaryText) !== '') {
                $summary = $facts->summaryText;
            } elseif ($summary === '') {
                $summary = "Agente {$agent->name} concluiu.";
            }

            if ($facts !== null) {
                $summary = CatalogAgentSummaryGuard::apply($summary, $facts);
            }

            return [
                'summary' => $summary,
                'steps' => $steps !== [] ? $steps : ['Execução via modelo e ferramentas concluída.'],
            ];
        } catch (\Throwable $exception) {
            if ($facts !== null && trim($facts->summaryText) !== '') {
                return [
                    'summary' => CatalogAgentSummaryGuard::apply($facts->summaryText, $facts),
                    'steps' => ["Modelo indisponível; resumo entregue pela consulta ao sistema: {$exception->getMessage()}"],
                ];
            }

            return [
                'summary' => "Falha ao executar agente {$agent->name}: {$exception->getMessage()}",
                'steps' => [],
            ];
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::logout();
            }
        }
    }

    /**
     * Agente delegado pelo copiloto (permission_role_id preenchido) roda como quem delegou: nunca com mais
     * permissões do que essa pessoa tem. Sem o usuário de origem, não roda. Os demais seguem o usuário de sistema.
     */
    private function resolveActingUser(Agent $agent): ?User
    {
        if (filled($agent->permission_role_id)) {
            return filled($agent->created_by) ? User::query()->find($agent->created_by) : null;
        }

        $configured = config('automation.acting_user_id');
        if (filled($configured)) {
            return User::query()->find($configured);
        }

        return User::query()->where('is_master', true)->first();
    }

    private function buildTask(
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument,
    ): string {
        if ($document !== null) {
            return 'Execute a missão para o documento em contexto, usando as ferramentas.';
        }

        if ($financialTitle !== null) {
            return 'Execute a missão para o título financeiro em contexto, usando as ferramentas.';
        }

        if ($fiscalDocument !== null) {
            return 'Execute a missão para o documento fiscal em contexto, usando as ferramentas.';
        }

        return 'Execute a varredura diária conforme a missão do cargo, consultando o sistema via ferramentas.';
    }

    /**
     * @return list<string>
     */
    private function extractToolSteps(mixed $response): array
    {
        $steps = [];

        if (! is_object($response) || ! property_exists($response, 'steps')) {
            return $steps;
        }

        foreach ($response->steps as $step) {
            if (! is_object($step) || ! property_exists($step, 'toolResults')) {
                continue;
            }

            foreach ($step->toolResults as $toolResult) {
                $name = is_object($toolResult) && property_exists($toolResult, 'name')
                    ? (string) $toolResult->name
                    : 'tool';
                $steps[] = "Ferramenta: {$name}";
            }
        }

        return $steps;
    }
}
