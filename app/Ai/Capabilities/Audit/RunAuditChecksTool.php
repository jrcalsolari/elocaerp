<?php

namespace App\Ai\Capabilities\Audit;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Roda as verificações determinísticas de auditoria do contexto atual (somente leitura).
 */
class RunAuditChecksTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CapabilityScope $scope,
        private readonly AuditCheckRegistry $checks,
        private readonly ?string $onlyCheck = null,
    ) {}

    public function description(): Stringable|string
    {
        return 'Roda as verificações de auditoria do contexto atual e devolve, para cada uma: check_ref, label, status (passed|failed), '
            .'summary, severity, count, records (entity_type, id, label) e correction (tool + label) quando existir correção preparável. '
            .'Também lista verificações puladas por falta de permissão. Use SEMPRE antes de apresentar a auditoria.';
    }

    public function handle(Request $request): Stringable|string
    {
        return $this->json($this->checks->run($this->user(), $this->scope, $this->onlyCheck));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
