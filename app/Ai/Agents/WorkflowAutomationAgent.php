<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\HasSharedAssistantTools;
use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\User;
use App\Services\Automation\AgentLlmRuntime;
use App\Services\Automation\AutomationToolRegistry;
use App\Support\Automation\AgentInstructionComposer;
use Laravel\Ai\Contracts\Agent as AiAgentContract;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

class WorkflowAutomationAgent implements AiAgentContract, HasTools
{
    use HasSharedAssistantTools;
    use LimitsAgentSteps;
    use Promptable;

    public function __construct(
        private readonly Agent $workflowAgent,
        private readonly User $actingUser,
        private readonly ?CommercialDocument $document,
        private readonly ?FinancialTitle $financialTitle = null,
        private readonly ?FiscalDocument $fiscalDocument = null,
        private readonly ?string $agentRunId = null,
    ) {}

    public function instructions(): Stringable|string
    {
        $autonomy = $this->workflowAgent->autonomy instanceof AgentAutonomy
            ? $this->workflowAgent->autonomy
            : AgentAutonomy::tryFrom((string) $this->workflowAgent->autonomy) ?? AgentAutonomy::Observe;

        $subject = $this->buildSubjectBlock();
        $composed = AgentInstructionComposer::forExecution($this->workflowAgent);

        return <<<PROMPT
Você é o cargo de automação "{$this->workflowAgent->name}" no Gestão Hub.

{$composed}

Autonomia deste cargo: {$autonomy->label()}.

## Procedimento obrigatório
1. Chame **GetCatalogAgentFactsTool** (cargos de catálogo) e cite cada identificador quando count > 0 — nunca diga que não foi possível identificar se a ferramenta listou registros.
2. Chame **GetAutomationTriggerContextTool** para confirmar o gatilho.
3. Use as demais ferramentas de consulta quando precisar de detalhe extra — **nunca** invente contagens nem listas.
4. Em documentos comerciais: **GetCommercialDocumentPartiesTool** → **ListCustomerCommercialDocumentsTool** antes de qualquer correção.
5. Se a autonomia for *Só apontar*, **não** altere registros; produza um resumo objetivo com números e até cinco exemplos.
6. Se permitir correção: **SetCommercialDocumentPartyTool** (vínculos no documento) ou **DelegateToScreenAgentForAutomationTool** (cadastros e módulos com copilot dedicado).
7. Respeite missão e limites das instruções do cargo.

Contexto do gatilho:
{$subject}

Responda em português do Brasil, de forma objetiva. O resumo final será exibido na auditoria de automação.
{$this->sharedConductInstructions()}
PROMPT;
    }

    /**
     * @return Tool[]
     */
    public function tools(): iterable
    {
        $autonomy = $this->workflowAgent->autonomy instanceof AgentAutonomy
            ? $this->workflowAgent->autonomy
            : AgentAutonomy::tryFrom((string) $this->workflowAgent->autonomy) ?? AgentAutonomy::Observe;

        return [
            ...app(AutomationToolRegistry::class)->toolsFor(
                $this->actingUser,
                $this->workflowAgent,
                $autonomy,
                $this->document,
                $this->financialTitle,
                $this->fiscalDocument,
                $this->agentRunId,
            ),
            // Busca e leitura na web só para cargos com o selo de internet ligado na Central.
            ...app(AgentLlmRuntime::class)->internetToolsFor($this->workflowAgent),
        ];
    }

    private function buildSubjectBlock(): string
    {
        $lines = [];

        if ($this->document !== null) {
            $type = $this->document->type instanceof \BackedEnum
                ? $this->document->type->value
                : (string) $this->document->type;
            $lines[] = "- Documento: {$this->document->number} (tipo {$type}, id {$this->document->id})";
        }

        if ($this->financialTitle !== null) {
            $lines[] = "- Título financeiro: {$this->financialTitle->description} (id {$this->financialTitle->id}, venc. {$this->financialTitle->due_date})";
        }

        if ($this->fiscalDocument !== null) {
            $lines[] = '- Documento fiscal: '.($this->fiscalDocument->number ?? $this->fiscalDocument->id).' (id '.$this->fiscalDocument->id.')';
        }

        if ($lines === []) {
            return '- Varredura agendada (sem registro único no gatilho).';
        }

        return implode("\n", $lines);
    }

    protected function agentRole(): string
    {
        return 'automation';
    }
}
