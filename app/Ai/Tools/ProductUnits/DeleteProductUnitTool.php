<?php

namespace App\Ai\Tools\ProductUnits;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ProductUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteProductUnitTool implements Approvable, Tool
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
        return 'Exclui unidade de produto. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_units.delete')) {
            return $error;
        }

        $unitId = (string) $request->string('product_unit_id');

        if ($unitId === '' || ! Str::isUuid($unitId)) {
            $stored = $this->context->productUnitEntity()['id'] ?? null;
            $unitId = is_string($stored) ? $stored : '';
        }

        if ($unitId === '' || ! Str::isUuid($unitId)) {
            $code = strtoupper(trim((string) $request->string('code')));

            if ($code !== '') {
                $unitId = (string) ProductUnit::query()->where('code', $code)->value('id');
            }
        }

        $unit = ProductUnit::query()->find($unitId);

        if (! $unit) {
            return $this->json(['error' => 'Unidade não encontrada.']);
        }

        $name = $unit->name;
        $code = $unit->code;
        $unit->delete();

        return $this->json([
            'success' => true,
            'product_unit_id' => $unitId,
            'name' => $name,
            'code' => $code,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_unit_id' => $schema->string()->description('UUID da unidade'),
            'code' => $schema->string()->description('Código alternativo para localizar'),
        ];
    }
}
