<?php

namespace App\Ai\Tools\ProductUnits;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StoreProductUnitRequest;
use App\Models\ProductUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateProductUnitTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function description(): Stringable|string
    {
        return 'Cria unidade de produto (pede confirmação na interface). Código deve ser único.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.product_units.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_units.create')) {
            return $error;
        }

        $payload = [
            'code' => strtoupper(trim((string) $request->string('code'))),
            'name' => trim((string) $request->string('name')),
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        $formRequest = new StoreProductUnitRequest;
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        try {
            $unit = ProductUnit::query()->create($validator->validated());
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $exception->errors()]);
        }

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
            'code' => $schema->string()->description('Código único, ex: UN, CX')->required(),
            'name' => $schema->string()->description('Nome descritivo')->required(),
            'active' => $schema->boolean()->description('Padrão true'),
        ];
    }
}
