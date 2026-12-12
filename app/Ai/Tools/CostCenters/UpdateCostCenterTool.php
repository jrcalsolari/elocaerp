<?php

namespace App\Ai\Tools\CostCenters;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\UpdateCostCenterRequest;
use App\Models\CostCenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateCostCenterTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza centro de custo existente. cost_center_id ou code para localizar.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.cost_centers.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.cost_centers.update')) {
            return $error;
        }

        $center = $this->resolveCenter($request);

        if (! $center instanceof CostCenter) {
            return $center;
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
            'code' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('cost_centers', 'code')->ignore($center)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'active' => ['boolean'],
        ];
        $formRequest = new UpdateCostCenterRequest;
        $validator = Validator::make($payload, $rules, $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $center->update($validator->validated());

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
            'cost_center_id' => $schema->string()->description('UUID do centro de custo'),
            'code' => $schema->string()->description('Código para localizar ou alterar'),
            'name' => $schema->string(),
            'active' => $schema->boolean(),
        ];
    }

    private function resolveCenter(Request $request): CostCenter|string
    {
        $centerId = (string) $request->string('cost_center_id');

        if ($centerId === '' || ! Str::isUuid($centerId)) {
            $stored = $this->context->costCenterEntity()['id'] ?? null;
            $centerId = is_string($stored) ? $stored : '';
        }

        if ($centerId !== '' && Str::isUuid($centerId)) {
            $center = CostCenter::query()->find($centerId);

            if ($center) {
                return $center;
            }
        }

        $code = strtoupper(trim((string) $request->string('code')));

        if ($code !== '') {
            $center = CostCenter::query()->where('code', $code)->first();

            if ($center) {
                return $center;
            }
        }

        return $this->json(['error' => 'Centro de custo não encontrado. Use QueryCostCentersTool.']);
    }
}
