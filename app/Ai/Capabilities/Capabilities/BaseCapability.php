<?php

namespace App\Ai\Capabilities\Capabilities;

use App\Ai\Capabilities\CapabilityAvailability;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Contracts\CopilotCapability;
use App\Ai\Capabilities\Probes\ProbeRegistry;
use App\Ai\Capabilities\Probes\RunCapabilityProbesTool;
use App\Models\User;

/**
 * Comportamento comum das capacidades: tools de verificação, regras de honestidade e contrato de saída.
 */
abstract class BaseCapability implements CopilotCapability
{
    public function inputRules(): array
    {
        return [];
    }

    public function userMessage(array $input): string
    {
        return $this->label();
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function tools(User $user, CapabilityScope $scope, array $input): array
    {
        return [new RunCapabilityProbesTool($scope, app(ProbeRegistry::class))];
    }

    public function availability(User $user, CapabilityScope $scope): CapabilityAvailability
    {
        if (! $scope->isOperationalDomain()) {
            return CapabilityAvailability::unavailable('Disponível nas telas de operação (comercial, financeiro, fiscal, campo, estoque, parceiros e produtos); cadastros e configurações não têm o que analisar aqui.');
        }

        if (app(ProbeRegistry::class)->applicable($scope) === []) {
            return CapabilityAvailability::unavailable('Ainda não há verificações para esta tela.');
        }

        return CapabilityAvailability::available();
    }

    /**
     * Regras que valem para toda capacidade.
     */
    protected function sharedRules(CapabilityScope $scope): string
    {
        return <<<PROMPT
Contexto resolvido da tela:
{$scope->describe()}

Regras inegociáveis:
- Somente leitura: você não altera registros nesta ferramenta.
- Números, valores e registros vêm das tools (RunCapabilityProbesTool, consultas). Nunca invente valores, ids ou registros.
- Se a tela tiver QueryEntityTool, use-a para contagens, totais (totals) e distribuição por situação (countByStatus) da listagem: esses valores já vêm somados pelo servidor — nunca some você mesmo.
- Não invente problemas para preencher a tela. Se nada relevante foi encontrado, diga claramente e mostre o que foi verificado.
- Também não esconda problemas: se alguma verificação voltou com atenção (attention), nunca diga que "está tudo em conformidade". Cite o ponto, mesmo que ele não tenha valor em dinheiro.
- Diferencie fato comprovado, hipótese e informação insuficiente. Correlação não é causa.
- Textos curtos, em português do Brasil, sem markdown nos blocos.
- Termine chamando PresentCopilotResultTool com os blocos. Depois responda em 1–3 frases resumindo o principal (o detalhe já está nos blocos).
PROMPT;
    }
}
