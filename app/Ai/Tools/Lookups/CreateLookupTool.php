<?php

namespace App\Ai\Tools\Lookups;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\Lookups\Concerns\ResolvesLookupDefinition;
use App\Models\AddressType;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateLookupTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesLookupDefinition;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Cria registro no cadastro auxiliar atual (pede confirmação na interface). Nome deve ser único.';
    }

    protected function mutationPermission(): string
    {
        return $this->lookupDefinition($this->context)['permissions']['create'];
    }

    public function handle(Request $request): Stringable|string
    {
        $definition = $this->lookupDefinition($this->context);

        if ($error = $this->checkPermission($definition['permissions']['create'])) {
            return $error;
        }

        $payload = [
            'name' => trim((string) $request->string('name')),
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        if ($definition['entity_type'] === 'address_type') {
            $payload['is_primary'] = $request->has('is_primary') ? $request->boolean('is_primary') : false;
        }

        $validator = Validator::make($payload, $this->rules($definition));

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        $validated = $validator->validated();
        $modelClass = $this->modelClass($definition);

        $record = DB::transaction(function () use ($definition, $modelClass, $validated) {
            if ($definition['entity_type'] === 'address_type' && ! empty($validated['is_primary'])) {
                AddressType::clearOtherPrimaries();
            }

            return $modelClass::query()->create($validated);
        });

        return $this->json($this->successPayload($definition, $record));
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function rules(array $definition): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255', Rule::unique($definition['table'], 'name')],
            'active' => ['boolean'],
        ];

        if ($definition['entity_type'] === 'address_type') {
            $rules['is_primary'] = ['boolean'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function successPayload(array $definition, Model $record): array
    {
        $entityIdKey = $definition['entity_id_key'];

        return [
            'success' => true,
            'lookup_key' => $definition['key'],
            $entityIdKey => $record->getKey(),
            'name' => $record->getAttribute('name'),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', $entityIdKey => $record->getKey()],
            ],
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nome do registro')->required(),
            'active' => $schema->boolean()->description('Padrão true'),
            'is_primary' => $schema->boolean()->description('Somente tipos de endereço — marcar como principal'),
        ];
    }
}
