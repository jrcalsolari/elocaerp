<?php

namespace App\Ai\Tools\PdvRegisters;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PdvRegister;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeletePdvRegisterTool implements Approvable, Tool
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
        return 'Exclui caixa PDV. Confirmação na UI. Bloqueia se turno aberto.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_registers.delete')) {
            return $error;
        }

        $registerId = (string) $request->string('pdv_register_id');

        if ($registerId === '' || ! Str::isUuid($registerId)) {
            $stored = $this->context->pdvRegisterEntity()['id'] ?? null;
            $registerId = is_string($stored) ? $stored : '';
        }

        if ($registerId === '' || ! Str::isUuid($registerId)) {
            $name = trim((string) $request->string('name'));

            if ($name !== '') {
                $registerId = (string) PdvRegister::query()->where('name', $name)->value('id');
            }
        }

        $register = PdvRegister::query()->find($registerId);

        if (! $register) {
            return $this->json(['error' => 'Caixa não encontrado.']);
        }

        if ($register->sessions()->where('status', 'open')->exists()) {
            return $this->json(['error' => 'Não é possível excluir um caixa com turno aberto.']);
        }

        $name = $register->name;
        $register->delete();

        return $this->json([
            'success' => true,
            'pdv_register_id' => $registerId,
            'name' => $name,
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'pdv_register_id' => $schema->string()->description('UUID do caixa'),
            'name' => $schema->string()->description('Nome para localizar'),
        ];
    }
}
