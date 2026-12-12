<?php

namespace App\Ai\Tools\Lookups;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Lookups\Concerns\ResolvesLookupDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryLookupsTool implements Tool
{
    use AuthorizesErpTool;
    use ResolvesLookupDefinition;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista registros do cadastro auxiliar atual. Use antes de criar para evitar duplicidade.';
    }

    public function handle(Request $request): Stringable|string
    {
        $definition = $this->lookupDefinition($this->context);

        if ($error = $this->checkPermission($definition['permissions']['view'])) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $modelClass = $this->modelClass($definition);
        $query = $modelClass::query()->orderBy('name');

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $records = $query->limit(25)->get();

        return $this->json([
            'total' => $records->count(),
            'lookup_key' => $definition['key'],
            'items' => $records->map(fn (Model $record) => $this->serializeRecord($definition, $record))->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function serializeRecord(array $definition, Model $record): array
    {
        $payload = [
            'id' => $record->getKey(),
            'name' => $record->getAttribute('name'),
            'active' => (bool) $record->getAttribute('active'),
        ];

        if ($definition['entity_type'] === 'address_type') {
            $payload['is_primary'] = (bool) $record->getAttribute('is_primary');
        }

        return $payload;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por nome'),
        ];
    }
}
