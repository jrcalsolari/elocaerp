<?php

namespace App\Ai\Tools\Lookups;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Lookups\Concerns\ResolvesLookupDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteLookupTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;
    use ResolvesLookupDefinition;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui registro do cadastro auxiliar atual. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        $definition = $this->lookupDefinition($this->context);

        if ($error = $this->checkPermission($definition['permissions']['delete'])) {
            return $error;
        }

        $record = $this->resolveRecord($request, $definition);

        if (is_string($record)) {
            return $record;
        }

        if ($definition['entity_type'] === 'address_type' && $record->getAttribute('is_primary')) {
            return $this->json(['error' => 'Não é possível excluir o tipo principal de endereço.']);
        }

        $name = $record->getAttribute('name');
        $entityIdKey = $definition['entity_id_key'];
        $recordId = $record->getKey();
        $record->delete();

        return $this->json([
            'success' => true,
            'lookup_key' => $definition['key'],
            $entityIdKey => $recordId,
            'name' => $name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function resolveRecord(Request $request, array $definition): Model|string
    {
        $entityIdKey = $definition['entity_id_key'];
        $modelClass = $this->modelClass($definition);
        $recordId = (string) $request->string('id');

        if ($recordId === '' || ! Str::isUuid($recordId)) {
            $stored = $this->context->lookupEntity($definition['entity_type'])['id'] ?? null;
            $recordId = is_string($stored) ? $stored : '';
        }

        if ($recordId !== '' && Str::isUuid($recordId)) {
            $record = $modelClass::query()->find($recordId);

            if ($record) {
                return $record;
            }
        }

        $name = trim((string) $request->string('name'));

        if ($name !== '') {
            $record = $modelClass::query()->where('name', $name)->first();

            if ($record) {
                return $record;
            }
        }

        return $this->json(['error' => "Registro não encontrado. Use QueryLookupsTool ou informe {$entityIdKey}."]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('UUID do registro'),
            'name' => $schema->string()->description('Nome alternativo para localizar'),
        ];
    }
}
