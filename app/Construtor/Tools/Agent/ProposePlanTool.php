<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Registra o plano da tela para o usuário aprovar. O estúdio desenha uma prévia visual com os
 * componentes reais do kit a partir das seções (tipos genéricos), sem custo extra de IA.
 */
class ProposePlanTool implements Tool
{
    use RunsInAgentTurn;

    public const SECTION_TYPES = ['header', 'filters', 'kpis', 'chart', 'table', 'form', 'kanban', 'detail', 'actions', 'text'];

    public function description(): Stringable|string
    {
        return 'Registra o plano da tela para o usuário revisar e aprovar antes da construção (gera também uma prévia visual). '
            .'Seções na ordem em que aparecem na tela; items = rótulos concretos, só o texto visível na tela (header → rótulos dos botões de ação, ex. "Novo título"; kpis → nomes dos indicadores; chart → nomes das séries; table → colunas; form → campos; kanban → colunas). '
            .'Use rótulos de negócio em português, específicos para o pedido. Chame uma vez, no fim do modo plano.';
    }

    public function handle(Request $request): Stringable|string
    {
        $sections = [];

        foreach ((array) ($request['sections'] ?? []) as $section) {
            if (! is_array($section)) {
                continue;
            }

            $type = in_array($section['type'] ?? null, self::SECTION_TYPES, true) ? $section['type'] : 'text';
            $sections[] = array_filter([
                'type' => $type,
                'title' => trim((string) ($section['title'] ?? '')),
                'description' => trim((string) ($section['description'] ?? '')),
                'items' => array_values(array_slice(array_filter(array_map(fn ($item) => trim((string) $item), (array) ($section['items'] ?? []))), 0, 24)),
                'chart_type' => in_array($section['chart_type'] ?? null, ['bar', 'line', 'pie'], true) ? $section['chart_type'] : null,
            ], fn ($value) => $value !== '' && $value !== null && $value !== []);
        }

        if ($sections === []) {
            return $this->json(['error' => 'Informe ao menos uma seção.']);
        }

        $this->run->step('ProposePlanTool', 'Montando o plano e a prévia');
        $this->run->proposePlan([
            'title' => trim((string) ($request['title'] ?? $this->run->page->name)),
            'summary' => trim((string) ($request['summary'] ?? '')),
            'sections' => $sections,
            'data_sources' => array_values(array_filter(array_map('strval', (array) ($request['data_sources'] ?? [])))),
            'questions' => array_values(array_filter(array_map('strval', (array) ($request['questions'] ?? [])))),
        ]);

        return $this->json(['ok' => true, 'message' => 'Plano registrado. Responda ao usuário com um resumo curto e peça a aprovação.']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Título da tela.')->required(),
            'summary' => $schema->string()->description('Objetivo da tela em 1–2 frases.')->required(),
            'sections' => $schema->array()->items($schema->object([
                'type' => $schema->string()->enum(self::SECTION_TYPES)->required(),
                'title' => $schema->string()->required(),
                'description' => $schema->string(),
                'items' => $schema->array()->items($schema->string()),
                'chart_type' => $schema->string()->enum(['bar', 'line', 'pie']),
            ]))->description('Seções da tela, em ordem.')->required(),
            'data_sources' => $schema->array()->items($schema->string())->description('De onde vêm os dados, em linguagem de negócio (ex.: "Contas a receber do ERP").'),
            'questions' => $schema->array()->items($schema->string())->description('Dúvidas que o usuário pode responder ao ajustar o plano (opcional).'),
        ];
    }
}
