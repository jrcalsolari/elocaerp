<?php

namespace App\Ai\Capabilities\Capabilities;

use App\Ai\Capabilities\CapabilityScope;

class BlindSpotAnalysisCapability extends BaseCapability
{
    public function key(): string
    {
        return 'blind_spot_analysis';
    }

    public function label(): string
    {
        return 'O que não estou vendo?';
    }

    public function icon(): string
    {
        return 'eye';
    }

    public function description(): string
    {
        return 'Descubra riscos, problemas e oportunidades que você pode não estar percebendo.';
    }

    public function interaction(): string
    {
        return self::INTERACTION_INSTANT;
    }

    public function priority(CapabilityScope $scope): int
    {
        return $scope->hasRecord() ? 100 : 90;
    }

    public function allowedBlocks(): array
    {
        return ['finding_card', 'kpi_group', 'analysis_coverage'];
    }

    public function instructions(CapabilityScope $scope, array $input): string
    {
        return <<<PROMPT
FERRAMENTA: "O que não estou vendo?" — descobrir o que o usuário provavelmente NÃO está vendo nesta tela.

Passos:
1. Chame RunCapabilityProbesTool.
2. Para cada verificação com status attention, avalie se é relevante. Se precisar de contexto adicional (ex.: histórico, outro módulo), use as tools de consulta disponíveis — sem extrapolar.
3. Monte um finding_card por descoberta relevante (máximo 6, mais grave primeiro):
   - title: a descoberta em uma frase; category e severity coerentes; explanation: por que importa;
   - impact: consequência concreta (use os valores dos probes); evidence: fatos curtos dos probes;
   - records: os registros dos probes; recommendation e action: o próximo passo prático;
   - probe_ref: o probe que sustenta; recurrence_candidate=true quando a situação tende a se repetir (ex.: faturamento esquecido, duplicidade, orçamento parado).
4. Inclua sempre um analysis_coverage (o sistema lista o que foi verificado).
5. Se nenhuma verificação exigir atenção: não crie cards; envie só analysis_coverage com note dizendo que nada relevante foi encontrado.

{$this->sharedRules($scope)}
PROMPT;
    }
}
