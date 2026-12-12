<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitContextResolver;
use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Ai\CockpitIndicatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ResolveRelativeDateTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitContextResolver $context,
        private readonly CockpitIndicatorService $indicators,
    ) {}

    public function description(): Stringable|string
    {
        return 'Converte linguagem natural de período em intervalo de datas (from, to, label) no timezone do tenant. '
            .'Use sempre que o usuário mencionar hoje, ontem, esta semana, mês passado, últimos N dias, este ano, todo o histórico, desde a primeira venda, etc. '
            .'Retorno de sucesso: { from: "YYYY-MM-DD", to: "YYYY-MM-DD", label: "..." } — opcionalmente all_time: true quando for histórico completo. '
            .'Retorno de erro: { error, supported_phrases[] }. '
            .'Nunca calcule datas manualmente; passe from/to retornados para GetSalesSummaryTool, GetBillingSummaryTool, QueryFinancialTitlesTool e similares.';
    }

    public function handle(Request $request): Stringable|string
    {
        $phrase = (string) $request->string('phrase');

        try {
            $range = $this->indicators->resolveRelativeDate($phrase, $this->context->timezone());
        } catch (\InvalidArgumentException $exception) {
            return $this->json([
                'error' => $exception->getMessage(),
                'supported_phrases' => $this->indicators->supportedRelativeDatePhrases(),
            ]);
        }

        return $this->json($range);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'phrase' => $schema->string()->description(CockpitToolDocs::RELATIVE_PHRASE)->required(),
        ];
    }
}
