<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitToolRegistry;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListCockpitToolsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitToolRegistry $registry,
    ) {}

    public function description(): Stringable|string
    {
        return 'Catálogo completo das ferramentas disponíveis para consultar o ERP. '
            .'Retorna nome, descrição detalhada e parâmetros (nome, tipo, obrigatório, descrição) de cada tool. '
            .'Invoque quando não souber qual tool usar para responder ou quiser comparar opções (ex.: vendas totais vs top produtos vs detalhamento em lista). '
            .'Não executa consultas ao ERP — apenas documentação das capacidades.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.documents.view')) {
            return $error;
        }

        return $this->json([
            'tools' => $this->registry->catalog(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
