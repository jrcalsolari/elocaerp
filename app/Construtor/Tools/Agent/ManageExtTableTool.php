<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Runtime\AgentRun;
use App\Construtor\Schema\SchemaOperationValidator;
use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use App\Models\ConstrutorSchemaTable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

/**
 * Persistência própria da tela quando o ERP não tem a entidade: tabelas ext_* com CRUD em /api/v1/ext/{slug}.
 */
class ManageExtTableTool implements Tool
{
    use RunsInAgentTurn {
        RunsInAgentTurn::__construct as private initRun;
    }

    public function __construct(AgentRun $run, private readonly SchemaOperationValidator $validator)
    {
        $this->initRun($run);
    }

    public function description(): Stringable|string
    {
        $types = implode(', ', (array) config('construtor.schema_store.allowed_column_types', []));

        return 'Lista ou cria/altera tabelas extras da empresa (ext_*) para guardar dados que o ERP não possui (ex.: colunas de um kanban, anotações, vínculos). '
            .'Cada tabela ganha CRUD em /api/v1/ext/{slug}. Prefira sempre as APIs do ERP; use ext só para o que não existe. '
            .'action=list mostra as existentes. action=apply recebe operations: '
            .'[{"action":"create_table","slug":"minha_tabela","label":"…","columns":[{"name":"titulo","type":"string","nullable":false}]}] '
            .'ou [{"action":"alter_table","slug":"…","add_columns":[…]}]. Tipos de coluna: '.$types.'. '
            .'FK para outra ext do mesmo lote: "{slug}.id". '
            .'As operações são validadas na hora e criadas junto com a tela, quando ela passar na verificação (se a tela falhar, nada é criado); já pode usar /api/v1/ext/{slug} no código.';
    }

    public function handle(Request $request): Stringable|string
    {
        $action = (string) ($request['action'] ?? 'list');

        if ($action === 'list') {
            $this->run->step('ManageExtTableTool', 'Consultando tabelas extras');

            return $this->json([
                'tables' => ConstrutorSchemaTable::query()->get()->map(fn (ConstrutorSchemaTable $table) => [
                    'slug' => $table->slug,
                    'api' => '/api/v1/ext/'.$table->slug,
                    'columns' => $table->columns(),
                ])->values()->all(),
            ]);
        }

        if ($error = $this->buildOnly()) {
            return $error;
        }

        $operations = array_values(array_filter((array) ($request['operations'] ?? []), 'is_array'));

        if ($operations === []) {
            return $this->json(['error' => 'Informe operations.']);
        }

        $this->run->step('ManageExtTableTool', 'Planejando a estrutura de dados da tela');

        try {
            $errors = $this->validator->validate([...$this->run->pendingExtOperations(), ...$operations]);
        } catch (Throwable $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        if ($errors !== []) {
            return $this->json(['error' => 'Operação recusada.', 'details' => $errors]);
        }

        $slugs = array_values(array_filter(array_map(
            fn (array $operation) => ($operation['action'] ?? null) === 'create_table' ? (string) ($operation['slug'] ?? '') : '',
            $operations,
        )));

        $this->run->queueExtOperations($operations);
        $this->run->recordExtTables($slugs);

        return $this->json([
            'ok' => true,
            'pending' => true,
            'tables' => $slugs,
            'apis' => array_map(fn (string $slug) => '/api/v1/ext/'.$slug, $slugs),
            'note' => 'Validado. Será criado quando a tela for aplicada.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'apply'])->description('list (padrão) ou apply.')->required(),
            'operations' => $schema->array()->items($schema->object())->description('Operações create_table/alter_table (só com action=apply).'),
        ];
    }
}
