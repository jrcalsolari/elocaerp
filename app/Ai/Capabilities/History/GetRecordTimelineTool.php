<?php

namespace App\Ai\Capabilities\History;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Linha do tempo real do registro aberto (somente leitura).
 */
class GetRecordTimelineTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CapabilityScope $scope,
        private readonly RecordTimelineBuilder $builder,
    ) {}

    public function description(): Stringable|string
    {
        return 'Devolve a linha do tempo do registro aberto montada de fontes reais: eventos com id, at (data), kind, title, actor, '
            .'changes (campo, valor anterior → novo), notes (justificativa/observação registrada), amount e records. '
            .'Use antes de explicar o histórico; os eventos e valores vêm daqui.';
    }

    public function handle(Request $request): Stringable|string
    {
        $record = $this->scope->record;
        $timeline = $record ? $this->builder->build($record['entity_type'], $record['id'], $this->user()) : null;

        return $this->json($timeline ?? ['error' => 'Não há histórico disponível para o registro aberto (ou sem permissão).']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
