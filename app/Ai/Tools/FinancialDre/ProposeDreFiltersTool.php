<?php

namespace App\Ai\Tools\FinancialDre;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeDreFiltersTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Altera mês ou base de comparação na tela de DRE.';
    }

    public function handle(Request $request): Stringable|string
    {
        $filters = array_filter([
            'month' => $request->has('month') ? (string) $request->string('month') : null,
            'compare' => $request->has('compare') ? (string) $request->string('compare') : null,
        ], fn ($value) => $value !== null && $value !== '');

        if ($filters === []) {
            return json_encode(['error' => 'Informe month e/ou compare.'], JSON_UNESCAPED_UNICODE);
        }

        return json_encode([
            'success' => true,
            'filters' => $filters,
            'ui_actions' => [
                ['type' => 'apply_dashboard_filters', 'filters' => $filters],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'month' => $schema->string()->description('YYYY-MM'),
            'compare' => $schema->string()->description('previous_month|previous_year'),
        ];
    }
}
