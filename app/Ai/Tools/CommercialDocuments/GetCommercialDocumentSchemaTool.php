<?php

namespace App\Ai\Tools\CommercialDocuments;

use App\Ai\Catalog\DatabaseSchemaCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Schema vivo (colunas + comentários + FKs) das tabelas de documentos comerciais.
 */
class GetCommercialDocumentSchemaTool implements Tool
{
    use AuthorizesErpTool;
    use ResolvesCommercialDocumentScope;

    private const TABLES = ['commercial_documents', 'commercial_document_items', 'commercial_document_parties', 'billing_cycles'];

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly DatabaseSchemaCatalog $catalog,
    ) {}

    public function description(): Stringable|string
    {
        return 'Schema atual (colunas com comentários e relações) de documentos comerciais, itens, partes (cliente, vendedor…) e ciclos de faturamento. Use antes de interpretar campos.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission($this->permissionForType($this->screenType($this->context)))) {
            return $error;
        }

        $graph = $this->catalog->resolveGraph('commercial', 0, self::TABLES);
        $tables = [];

        foreach (self::TABLES as $table) {
            $columns = $graph['tables'][$table]['columns'] ?? [];
            $tables[$table] = array_values(array_map(fn (array $column) => array_filter([
                'name' => $column['name'],
                'type' => $column['db_type'] ?? null,
                'comment' => ($column['comment'] ?? '') !== '' ? $column['comment'] : null,
            ]), $columns));
        }

        return $this->json(['tables' => $tables, 'relations' => $graph['edges'] ?? []]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
