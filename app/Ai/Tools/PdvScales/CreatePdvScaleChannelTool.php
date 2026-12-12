<?php

namespace App\Ai\Tools\PdvScales;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StorePdvScaleChannelRequest;
use App\Models\Branch;
use App\Models\PdvScale;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreatePdvScaleChannelTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Adiciona canal serial a uma balança existente.';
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

        $scaleId = (string) $request->string('pdv_scale_id');

        if ($scaleId === '' || ! Str::isUuid($scaleId)) {
            $stored = $this->context->pdvScaleEntity()['id'] ?? null;
            $scaleId = is_string($stored) ? $stored : '';
        }

        if ($scaleId === '' || ! Str::isUuid($scaleId)) {
            $name = trim((string) $request->string('scale_name'));

            if ($name !== '') {
                $scaleId = (string) PdvScale::query()->where('name', $name)->value('id');
            }
        }

        $scale = PdvScale::query()->find($scaleId);

        if (! $scale) {
            return $this->json(['error' => 'Balança não encontrada.']);
        }

        $branchId = (string) $request->string('branch_id');

        if ($branchId === '' || ! Branch::query()->whereKey($branchId)->exists()) {
            $branchName = trim((string) $request->string('branch_name'));
            $branchId = $branchName !== ''
                ? (string) Branch::query()->where('name', 'like', "%{$branchName}%")->value('id')
                : '';
        }

        $payload = [
            'branch_id' => $branchId !== '' ? $branchId : null,
            'port' => trim((string) $request->string('port')) ?: null,
            'baud_rate' => $request->has('baud_rate') ? (int) $request->integer('baud_rate') : null,
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        $formRequest = new StorePdvScaleChannelRequest;
        $validator = Validator::make($payload, $formRequest->rules());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $channel = $scale->channels()->create($validator->validated());

        return $this->json([
            'success' => true,
            'pdv_scale_id' => $scale->id,
            'pdv_scale_channel_id' => $channel->id,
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
            'pdv_scale_id' => $schema->string()->description('UUID da balança'),
            'scale_name' => $schema->string()->description('Nome da balança para lookup'),
            'branch_id' => $schema->string(),
            'branch_name' => $schema->string(),
            'port' => $schema->string(),
            'baud_rate' => $schema->integer(),
            'active' => $schema->boolean(),
        ];
    }
}
