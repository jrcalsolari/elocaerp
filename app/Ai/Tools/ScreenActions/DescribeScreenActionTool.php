<?php

namespace App\Ai\Tools\ScreenActions;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\ScreenActions\Concerns\ResolvesScreenActions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Mostra ao agente como executar uma ação da tela: campos do payload (do FormRequest da tela), obrigatórios,
 * opções aceitas, relações a resolver e, com registro, a situação atual e as transições disponíveis.
 */
class DescribeScreenActionTool implements Tool
{
    use ResolvesScreenActions;

    public function __construct(private readonly AiAssistantContext $context) {}

    public function description(): Stringable|string
    {
        return 'Descreve uma ação desta tela antes de executá-la: campos do payload com obrigatoriedade, tipo, opções e relações '
            .'(campo com relation → pegue o id com LookupRecordsTool). Com record_id (ou registro aberto na tela) traz a situação '
            .'atual e as transições disponíveis. Use antes de ExecuteScreenActionTool sempre que não souber os campos.';
    }

    public function handle(Request $request): Stringable|string
    {
        $action = $this->findAction((string) $request->string('action'));

        if ($action === null) {
            return $this->unknownActionError((string) $request->string('action'));
        }

        $recordId = $this->recordIdFor($action, $request);
        $boundRequest = $this->runner()->boundRequest($action, $recordId);
        $record = $this->runner()->resolveRecord($action, $recordId);
        $summary = $this->recordSummary($record);
        $fields = null;

        if ($action->formRequest !== null) {
            $model = $action->recordModel ?? $this->catalog()->screenModel($this->context->route);
            $instance = $model !== null ? new $model : null;
            $fields = $this->schemaReader()->describe($action->formRequest, $boundRequest, $instance?->getTable(), $instance?->getConnectionName());
            $transitionField = (string) config('ai_assistant.screen_actions.transition_field', 'status');

            if (isset($fields[$transitionField]) && ! empty($summary['available_transitions'])) {
                $fields[$transitionField]['options'] = $summary['available_transitions'];
                $fields[$transitionField]['note'] = 'Somente estas transições valem para o registro agora.';
            }
        }

        return $this->json(array_filter([
            ...$action->summary(),
            'record' => $summary,
            'record_missing' => $action->requiresRecord() && $record === null
                ? 'Informe record_id (id/UUID) do registro; consulte-o com as ferramentas de consulta da tela ou LookupRecordsTool target=record.'
                : null,
            'fields' => $fields,
            'note' => match ($action->payloadKind()) {
                'none' => 'Esta ação não recebe campos: basta o registro e a confirmação do usuário.',
                'undeclared' => 'A tela lê os campos sem declarar regras: envie só o que o usuário informou; erros voltam na execução.',
                default => null,
            },
        ], fn ($value) => $value !== null));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->description('Nome da ação, exatamente como listado nas ações da tela (ex.: operation.sales.store)')->required(),
            'record_id' => $schema->string()->description('Id (UUID) do registro, para ações sobre um registro. Omitido: usa o registro aberto na tela'),
        ];
    }
}
