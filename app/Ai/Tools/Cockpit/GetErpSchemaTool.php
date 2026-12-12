<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Catalog\DatabaseSchemaCatalog;
use App\Ai\Support\ErpDataQuery\ErpDataQueryCatalog;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetErpSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly DatabaseSchemaCatalog $catalog,
        private readonly ErpDataQueryCatalog $queryCatalog,
    ) {}

    public function description(): Stringable|string
    {
        return 'Grafo do schema do banco do ERP: tabelas, colunas com comentários (significado, valores de enum) e relações (FKs). '
            .'Use antes de QueryErpDataTool para descobrir quais tabelas, colunas e joins responder uma pergunta ad hoc. '
            .'Passe tables com as tabelas de partida (ex.: ["commercial_documents","partners"]) ou domain '
            .'(partners, commercial, operation, field, fiscal, financial, products, organization). '
            .'Só retorna tabelas e colunas que o usuário pode consultar; a coluna id (chave primária) é omitida, mas existe em todas as tabelas.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('cockpit.view')) {
            return $error;
        }

        $visible = array_flip($this->queryCatalog->tablesVisibleTo($this->user()));
        $requestedTables = array_values(array_filter(
            array_map(fn ($table) => strtolower(trim((string) $table)), $request->array('tables')),
            fn (string $table) => isset($visible[$table]),
        ));

        $domain = (string) $request->string('domain', 'commercial');
        $maxDepth = $request->has('max_depth') ? (int) $request->integer('max_depth') : 1;

        $graph = $this->catalog->resolveGraph($domain, $maxDepth, $requestedTables !== [] ? $requestedTables : null);

        return $this->json($this->filterGraph($graph, $visible));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tables' => $schema->array()->items($schema->string())->description('Tabelas de partida (preferível a domain quando você já sabe as tabelas).'),
            'domain' => $schema->string()->description('Domínio do ERP quando não souber as tabelas: commercial, financial, operation, field, fiscal, products, partners, organization.'),
            'max_depth' => $schema->integer()->description('Profundidade do grafo de relações (1–4, padrão 1). Valores maiores retornam mais tabelas relacionadas.'),
        ];
    }

    /**
     * Remove do grafo tabelas fora da allowlist/permissão e colunas negadas.
     *
     * @param  array<string, mixed>  $graph
     * @param  array<string, int>  $visible
     * @return array<string, mixed>
     */
    private function filterGraph(array $graph, array $visible): array
    {
        $tables = [];

        foreach ((array) ($graph['tables'] ?? []) as $name => $table) {
            if (! isset($visible[$name])) {
                continue;
            }

            $table['columns'] = array_values(array_map(
                fn (array $column) => array_filter([
                    'name' => $column['name'],
                    'type' => $column['db_type'] ?? null,
                    'comment' => ($column['comment'] ?? '') !== '' ? $column['comment'] : null,
                ], fn ($value) => $value !== null),
                array_filter(
                    (array) ($table['columns'] ?? []),
                    fn (array $column) => ! $this->queryCatalog->isDeniedColumn((string) $column['name']),
                ),
            ));

            if ($table['columns'] === []) {
                unset($table['columns']);
            }

            $tables[$name] = $table;
        }

        $edges = array_values(array_filter(
            (array) ($graph['graph']['edges'] ?? []),
            fn (array $edge) => isset($tables[explode('.', $edge['from'])[0]], $tables[explode('.', $edge['to'])[0]]),
        ));

        $config = $this->queryCatalog->tables();
        $notes = [];

        foreach (array_keys($tables) as $name) {
            if (! empty($config[$name]['discriminated'])) {
                $discriminator = $this->queryCatalog->discriminator($name);
                $notes[] = "{$name}: filtro {$discriminator['column']} obrigatório (".implode(', ', array_keys($discriminator['permissions'] ?? [])).').';
            }

            if (isset($config[$name]['requires'])) {
                $notes[] = "{$name}: consulte sempre com join em {$config[$name]['requires']}.";
            }
        }

        return [
            'root_tables' => $graph['root_tables'] ?? [],
            'relations' => $edges,
            'tables' => $tables,
            'notes' => $notes,
        ];
    }
}
