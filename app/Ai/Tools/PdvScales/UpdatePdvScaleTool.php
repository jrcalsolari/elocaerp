<?php

namespace App\Ai\Tools\PdvScales;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\UpdatePdvScaleRequest;
use App\Models\PdvScale;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdatePdvScaleTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza balança PDV.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.pdv_scales.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_scales.update')) {
            return $error;
        }

        $scale = $this->resolveScale($request);

        if (is_string($scale)) {
            return $scale;
        }

        $payload = [];

        if ($request->has('name') && (string) $request->string('name') !== '') {
            $payload['name'] = trim((string) $request->string('name'));
        }

        if ($request->has('model')) {
            $payload['model'] = trim((string) $request->string('model')) ?: null;
        }

        if ($request->has('active')) {
            $payload['active'] = $request->boolean('active');
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $formRequest = new UpdatePdvScaleRequest;
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $validated = $validator->validated();
        $validated['protocol'] = 'stub';
        $scale->update($validated);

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

    private function resolveScale(Request $request): PdvScale|string
    {
        $scaleId = (string) $request->string('pdv_scale_id');

        if ($scaleId === '' || ! Str::isUuid($scaleId)) {
            $stored = $this->context->pdvScaleEntity()['id'] ?? null;
            $scaleId = is_string($stored) ? $stored : '';
        }

        if ($scaleId !== '' && Str::isUuid($scaleId)) {
            $scale = PdvScale::query()->find($scaleId);

            if ($scale) {
                return $scale;
            }
        }

        $name = trim((string) $request->string('name'));

        if ($name !== '') {
            $scale = PdvScale::query()->where('name', $name)->first();

            if ($scale) {
                return $scale;
            }
        }

        return $this->json(['error' => 'Balança não encontrada. Use QueryPdvScalesTool.']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'pdv_scale_id' => $schema->string(),
            'name' => $schema->string(),
            'model' => $schema->string(),
            'active' => $schema->boolean(),
        ];
    }
}
