<?php

namespace App\Ai\Tools\ProductUnits;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\UpdateProductUnitRequest;
use App\Models\ProductUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateProductUnitTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza unidade existente. product_unit_id ou code para localizar.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.product_units.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_units.update')) {
            return $error;
        }

        $unit = $this->resolveUnit($request);

        if (! $unit instanceof ProductUnit) {
            return $unit;
        }

        $payload = [];

        if ($request->has('code') && (string) $request->string('code') !== '') {
            $payload['code'] = strtoupper(trim((string) $request->string('code')));
        }

        if ($request->has('name') && (string) $request->string('name') !== '') {
            $payload['name'] = trim((string) $request->string('name'));
        }

        if ($request->has('active')) {
            $payload['active'] = $request->boolean('active');
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $rules = [
            'code' => ['sometimes', 'required', 'string', 'max:10', Rule::unique('product_units', 'code')->ignore($unit)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'active' => ['boolean'],
        ];
        $formRequest = new UpdateProductUnitRequest;
        $validator = Validator::make($payload, $rules, $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $unit->update($validator->validated());

        return $this->json([
            'success' => true,
            'product_unit_id' => $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'product_unit_id' => $unit->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_unit_id' => $schema->string()->description('UUID da unidade'),
            'code' => $schema->string()->description('Código para localizar ou alterar'),
            'name' => $schema->string(),
            'active' => $schema->boolean(),
        ];
    }

    private function resolveUnit(Request $request): ProductUnit|string
    {
        $unitId = (string) $request->string('product_unit_id');

        if ($unitId === '' || ! Str::isUuid($unitId)) {
            $stored = $this->context->productUnitEntity()['id'] ?? null;
            $unitId = is_string($stored) ? $stored : '';
        }

        if ($unitId !== '' && Str::isUuid($unitId)) {
            $unit = ProductUnit::query()->find($unitId);

            if ($unit) {
                return $unit;
            }
        }

        $code = strtoupper(trim((string) $request->string('code')));

        if ($code !== '') {
            $unit = ProductUnit::query()->where('code', $code)->first();

            if ($unit) {
                return $unit;
            }
        }

        return $this->json(['error' => 'Unidade não encontrada. Use QueryProductUnitsTool.']);
    }
}
