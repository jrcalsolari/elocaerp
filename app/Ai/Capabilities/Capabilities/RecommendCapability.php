<?php

namespace App\Ai\Capabilities\Capabilities;

use App\Ai\Capabilities\CapabilityScope;
use Illuminate\Validation\Rule;

/**
 * "Recomendar": alternativas fundamentadas nos dados para decidir melhor (foco em otimização, não em descoberta).
 */
class RecommendCapability extends BaseCapability
{
    private const FOCUS = [
        'margin' => 'melhorar a margem',
        'fleet' => 'aproveitar melhor a frota/estoque',
        'costs' => 'reduzir custos',
        'commercial_terms' => 'melhor condição comercial para o cliente',
    ];

    public function key(): string
    {
        return 'recommend';
    }

    public function label(): string
    {
        return 'Recomendar';
    }

    public function icon(): string
    {
        return 'lightbulb';
    }

    public function description(): string
    {
        return 'Descubra alternativas e oportunidades para tomar melhores decisões.';
    }

    public function interaction(): string
    {
        return self::INTERACTION_INSTANT;
    }

    public function priority(CapabilityScope $scope): int
    {
        return $scope->hasRecord() ? 75 : 70;
    }

    public function inputRules(): array
    {
        return ['focus' => ['nullable', 'string', Rule::in(array_keys(self::FOCUS))]];
    }

    public function userMessage(array $input): string
    {
        $focus = self::FOCUS[$input['focus'] ?? ''] ?? null;

        return $focus ? "Recomendar: {$focus}" : $this->label();
    }

    public function allowedBlocks(): array
    {
        return ['recommendation_card', 'comparison_table', 'kpi_group', 'analysis_coverage'];
    }

    public function instructions(CapabilityScope $scope, array $input): string
    {
        $focus = self::FOCUS[$input['focus'] ?? ''] ?? null;
        $focusLine = $focus ? "Foco pedido pelo usuário: {$focus}." : 'Sem foco específico: escolha as 1–3 melhorias de maior benefício no contexto.';

        return <<<PROMPT
FERRAMENTA: "Recomendar" — melhorias concretas para decidir melhor, fundamentadas nos dados desta empresa.
{$focusLine}

Diferença para "O que não estou vendo?": aqui o foco é otimizar decisões (o que fazer melhor), não listar problemas escondidos.

Passos:
1. Chame RunCapabilityProbesTool e, se precisar, as consultas do especialista (ex.: histórico do cliente, preços praticados, ocupação).
2. Chame PresentCopilotResultTool com 1–3 recommendation_card:
   {"type":"recommendation_card","title","what":"o que fazer","why":"por que, com números das tools","benefit":"benefício esperado",
    "evidence":["fato"],"risks":["risco"],"alternatives":["alternativa"],"priority":"high|medium|low",
    "probe_refs":["probe que sustenta"],"records":[{"entity_type","id"}]}
   Toda recomendação PRECISA de probe_refs ou records reais — sem isso ela é descartada.
   Com duas ou mais alternativas comparáveis, acrescente um comparison_table (colunas = alternativas, linhas = critérios).
   Feche com analysis_coverage.
3. Responda em 1–2 frases com a recomendação principal.

Regras:
- Proibido conselho genérico que valeria para qualquer empresa ("revise seus preços", "invista em marketing", "melhore o atendimento").
- "what" deve ser uma ação concreta executável no ERP, citando registros e números: ex. "ajustar a diária do Gerador 5 kVA de R$ 90 para R$ 75 na tabela X",
  "oferecer as 12 betoneiras paradas aos 5 clientes que alugaram betoneira nos últimos 6 meses", "transferir 3 unidades da filial A para a B".
- Benefício estimado só com base em números das tools; deixe claro quando for estimativa.
- Se os dados não sustentam nenhuma recomendação, diga isso e mostre o que foi analisado.

{$this->sharedRules($scope)}
PROMPT;
    }
}
