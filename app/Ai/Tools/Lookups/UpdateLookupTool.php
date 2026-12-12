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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateLookupTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesLookupDefinition;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza registro existente. Use id ou name para localizar.';
    }

    protected function mutationPermission(): string
    {
        return $this->lookupDefinition($this->context)['permissions']['update'];
    }

    public function handle(Request $request): Stringable|string
    {
        $definition = $this->lookupDefinition($this->context);

        if ($error = $this->checkPermission($definition['permissions']['update'])) {
            return $error;
        }

        $record = $this->resolveRecord($request, $definition);

        if (is_string($record)) {
            return $record;
        }

        $payload = [];

        if ($request->has('name') && (string) $request->string('name') !== '') {
            $payload['name'] = trim((string) $request->string('name'));
        }

        if ($request->has('active')) {
            $payload['active'] = $request->boolean('active');
        }

        if ($definition['entity_type'] === 'address_type' && $request->has('is_primary')) {
            $payload['is_primary'] = $request->boolean('is_primary');
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        if ($definition['entity_type'] === 'address_type'
            && array_key_exists('is_primary', $payload)
            && empty($payload['is_primary'])
            && $record->getAttribute('is_primary')) {
            return $this->json([
                'error' => 'Não é possível desmarcar o tipo principal. Defina outro tipo como principal primeiro.',
            ]);
        }

        $validator = Validator::make($payload, $this->rules($definition, $record));

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        $validated = $validator->validated();

        DB::transaction(function () use ($definition, $record, $validated) {
            if ($definition['entity_type'] === 'address_type' && ! empty($validated['is_primary'])) {
                AddressType::clearOtherPrimaries((string) $record->getKey());
            }

            $record->update($validated);
        });

        $record->refresh();

        $entityIdKey = $definition['entity_id_key'];

        return $this->json([
            'success' => true,
            'lookup_key' => $definition['key'],
            $entityIdKey => $record->getKey(),
            'name' => $record->getAttribute('name'),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', $entityIdKey => $record->getKey()],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function rules(array $definition, Model $record): array
    {
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique($definition['table'], 'name')->ignore($record)],
            'active' => ['boolean'],
        ];

        if ($definition['entity_type'] === 'address_type') {
            $rules['is_primary'] = ['boolean'];
        }

        return $rules;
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
            'name' => $schema->string()->description('Nome para localizar ou alterar'),
            'active' => $schema->boolean(),
            'is_primary' => $schema->boolean()->description('Somente tipos de endereço'),
        ];
    }
}
