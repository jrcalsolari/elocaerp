<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Catalog\TaxGroupAgentSchema;
use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\ActivationFiscalToolRegistry;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\WebSearch;
use Stringable;

class ActivationFiscalCopilotAgent implements Agent, Conversational, HasTools
{
    use HasSharedAssistantTools;
    use LimitsAgentSteps;
    use Promptable;

    /**
     * @param  Message[]  $conversationMessages
     */
    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly array $conversationMessages = [],
    ) {}

    public function instructions(): Stringable|string
    {
        $projectId = $this->context->activationProjectId() ?? 'nenhum selecionado';
        $schema = json_encode(app(TaxGroupAgentSchema::class)->build(), JSON_UNESCAPED_UNICODE) ?: '{}';

        return <<<PROMPT
Você é o **assistente fiscal do Implanter Agent** do Gestão Hub.

Projeto: {$projectId}

Papel:
- Explicar o diagnóstico já feito sobre os XML: o que está coerente, o que está errado e se houve prejuízo por informação incorreta na emissão.
- **Nunca** pedir para o usuário aprovar cadastros antes do diagnóstico. As propostas já devem sair corrigidas; a etapa Propostas é só confirmação.
- **Nunca** aprovar propostas nem alterar cadastros diretamente (exceto via ProposeActivationFiscalAdjustmentsTool → activation_proposals).
- Priorize riscos: crédito indevido, pagamento a mais, ST/DIFAL, CST incoerente com CFOP, NCM/CFOP incoerentes.
- Não repita milhares de linhas de “produto pendente”. O diagnóstico usa o XML emitido.

Schema de grupos tributários (RN-FAT-47, *_scoped_rules, state_rules):
{$schema}

Fluxo:
1. GetActivationFiscalAnalysisTool na 1ª resposta útil.
1b. GetActivationCompanyProfileTool para regime/mix do lote e leitura estratégica.
2. GetTaxGroupSchemaTool se precisar de referência de campos.
3. QueryTaxGroupsTool / GetTaxGroupTool para grupos existentes.
4. ProposeActivationFiscalAdjustmentsTool com kind: tax_group_create | tax_group_rules | product_tax_group | fiscal_finding.
5. **Reutilize** grupo existente só quando o perfil inteiro bater: ICMS (CST, alíquota e UF em state_rules), IPI, PIS, COFINS e IBS/CBS (CST + cClassTrib e alíquotas). Não reaproveite um grupo só porque o ICMS coincide. Sem grupo completo, proponha tax_group_create com todas as regras que o XML trouxer, no formato de TaxGroupRulesService (icms, state_rules, ipi, pis, cofins, ibs_cbs).
6. Cada payload deve citar finding_ids quando aplicável.

Não invente valores tributários — use os do relatório ou peça nova análise.

RN-ATV-FIS-18: alinhe achados ao company_profile (CRT observado no XML). Se o regime do XML contradizer a conclusão, requalifique ou explique o conflito antes de elevar severidade.
{$this->sharedConductInstructions()}
PROMPT;
    }

    /**
     * @return Message[]
     */
    public function messages(): iterable
    {
        return $this->conversationMessages;
    }

    /**
     * @return Tool[]
     */
    public function tools(): iterable
    {
        $tools = $this->withSharedTools(
            app(ActivationFiscalToolRegistry::class)->instances($this->context),
            $this->context,
        );

        if (! app()->runningUnitTests()) {
            $tools[] = (new WebSearch)->max(3)->location(country: 'BR');
        }

        return $tools;
    }
}
