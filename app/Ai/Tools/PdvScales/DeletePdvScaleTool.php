<?php

namespace App\Ai\Tools\PdvScales;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PdvScale;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeletePdvScaleTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui balança PDV. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_scales.delete')) {
            return $error;
        }

        $scaleId = (string) $request->string('pdv_scale_id');

        if ($scaleId === '' || ! Str::isUuid($scaleId)) {
            $stored = $this->context->pdvScaleEntity()['id'] ?? null;
            $scaleId = is_string($stored) ? $stored : '';
        }

        if ($scaleId === '' || ! Str::isUuid($scaleId)) {
            $name = trim((string) $request->string('name'));

            if ($name !== '') {
                $scaleId = (string) PdvScale::query()->where('name', $name)->value('id');
            }
        }

        $scale = PdvScale::query()->find($scaleId);

        if (! $scale) {
            return $this->json(['error' => 'Balança não encontrada.']);
        }

        $name = $scale->name;
        $scale->delete();

        return $this->json([
            'success' => true,
            'pdv_scale_id' => $scaleId,
            'name' => $name,
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'pdv_scale_id' => $schema->string(),
            'name' => $schema->string(),
        ];
    }
}
