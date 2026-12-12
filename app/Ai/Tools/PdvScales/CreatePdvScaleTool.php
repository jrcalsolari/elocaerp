<?php

namespace App\Ai\Tools\PdvScales;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StorePdvScaleRequest;
use App\Models\PdvScale;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreatePdvScaleTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function description(): Stringable|string
    {
        return 'Cria balança PDV (pede confirmação na interface).';
    }

    protected function mutationPermission(): string
    {
        return 'settings.pdv_scales.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_scales.create')) {
            return $error;
        }

        $payload = [
            'name' => trim((string) $request->string('name')),
            'model' => trim((string) $request->string('model')) ?: null,
            'protocol' => 'stub',
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        $formRequest = new StorePdvScaleRequest;
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $scale = PdvScale::query()->create($validator->validated());

        return $this->json([
            'success' => true,
            'pdv_scale_id' => $scale->id,
            'name' => $scale->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'pdv_scale_id' => $scale->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nome da balança')->required(),
            'model' => $schema->string()->description('Modelo'),
            'active' => $schema->boolean(),
        ];
    }
}
