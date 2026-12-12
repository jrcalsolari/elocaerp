<?php

namespace App\Ai\Tools\CostCenters;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StoreCostCenterRequest;
use App\Models\CostCenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateCostCenterTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function description(): Stringable|string
    {
        return 'Cria centro de custo (pede confirmação na interface). Código deve ser único.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.cost_centers.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.cost_centers.create')) {
            return $error;
        }

        $payload = [
            'code' => strtoupper(trim((string) $request->string('code'))),
            'name' => trim((string) $request->string('name')),
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        $formRequest = new StoreCostCenterRequest;
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        try {
            $center = CostCenter::query()->create($validator->validated());
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $exception->errors()]);
        }

        return $this->json([
            'success' => true,
            'cost_center_id' => $center->id,
            'code' => $center->code,
            'name' => $center->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'cost_center_id' => $center->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()->description('Código único, ex: ADM, VENDAS')->required(),
            'name' => $schema->string()->description('Nome descritivo')->required(),
            'active' => $schema->boolean()->description('Padrão true'),
        ];
    }
}
