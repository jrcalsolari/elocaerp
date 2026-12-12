<?php

namespace App\Ai\Tools\FinancialTitles;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\FinancialTitles\Concerns\ResolvesFinancialTitles;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFinancialTitleTool implements Tool
{
    use ResolvesFinancialTitles;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Um único título: parceiro, datas, amount, paid_amount e remaining_amount (saldo em aberto). '
            .'Use para detalhe ou antes de baixar. Se a descrição casar com mais de um, peça o id. '
            .'Não use para totais, listas nem resumo por cliente.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.titles.view')) {
            return $error;
        }

        $resolved = $this->resolveFinancialTitle($request, $this->context);

        if (is_string($resolved)) {
            return $resolved;
        }

        return $this->json([
            'title' => $this->serializeTitle($resolved),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'financial_title_id' => $schema->string()->description('UUID do título. Prefira este quando a listagem já devolveu o id'),
            'description' => $schema->string()->description('Trecho único da descrição. Se houver mais de um, a tool pede o id'),
        ];
    }
}
