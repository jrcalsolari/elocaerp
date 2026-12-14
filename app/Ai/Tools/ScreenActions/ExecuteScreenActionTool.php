<?php

namespace App\Ai\Tools\ScreenActions;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenActions\ScreenAction;
use App\Ai\Support\ScreenActions\ScreenActionCatalog;
use App\Ai\Tools\ScreenActions\Concerns\ResolvesScreenActions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Executa uma ação da tela pela própria rota (mesmo FormRequest, permissão e Service do botão), sempre depois
 * da confirmação do usuário no cartão. Antes do cartão a ação é validada pelo mesmo caminho: se algo estiver
 * errado, o erro volta na hora para o agente corrigir e nenhum cartão inválido é mostrado.
 */
class ExecuteScreenActionTool implements Approvable, Tool
{
    use InteractsWithApprovals;
    use ResolvesScreenActions;

    /** @var array<string, array{0: ScreenAction, 1: string|null, 2: array<string, mixed>}|string> */
    private array $prepared = [];

    public function __construct(private readonly AiAssistantContext $context) {}

    public function description(): Stringable|string
    {
        return 'Executa uma ação desta tela (criar, alterar, mudar situação, faturar, cancelar, converter...) exatamente como o botão da tela. '
            .'Passe action (nome listado nas ações da tela), record_id quando a ação é sobre um registro (omitido = registro aberto na tela), '
            .'payload com os campos de DescribeScreenActionTool (ids de relação via LookupRecordsTool) e summary com uma frase curta '
            .'em português do que será feito. Dados válidos viram um cartão de confirmação para o usuário; erros voltam na hora para você corrigir.';
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        return is_string($this->prepare($request)) ? false : Approval::required('Aguardando confirmação na interface.');
    }

    public function handle(Request $request): Stringable|string
    {
        $prepared = $this->prepare($request);

        if (is_string($prepared)) {
            return $prepared;
        }

        [$action, $recordId, $payload] = $prepared;
        $outcome = $this->runner()->execute($action, $recordId, $payload, $this->catalog()->screenModel($this->context->route));

        if (! $outcome->ok) {
            return $this->json([
                'error' => $outcome->message ?? 'A tela recusou a ação.',
                'errors' => $outcome->errors,
                'field_errors' => $outcome->fieldErrors ?: null,
            ]);
        }

        $uiActions = [['type' => 'reload_list']];

        $openRecordId = $this->isRelatedAction($action)
            ? ($this->context->currentRecord()['id'] ?? null)
            : $outcome->resultRecordId;

        if ($openRecordId !== null && $action->method !== 'DELETE') {
            $uiActions[] = ['type' => 'open_workspace_record', 'route' => $this->context->route, 'record_id' => $openRecordId];
        }

        return $this->json(array_filter([
            'success' => true,
            'action' => $action->routeName,
            'message' => $outcome->message ?? 'Ação concluída pela tela.',
            'record_id' => $outcome->resultRecordId,
            'ui_actions' => $uiActions,
        ], fn ($value) => $value !== null));
    }

    /**
     * Ação de outra tela que parte de um registro desta (ex.: envio pedido na tela de locações): ao concluir,
     * a tela atual recarrega o registro aberto em vez de abrir o registro criado na tela dona da ação.
     */
    private function isRelatedAction(ScreenAction $action): bool
    {
        $prefix = ScreenActionCatalog::screenPrefix($this->context->route);

        return $prefix !== null && ! str_starts_with($action->routeName, $prefix);
    }

    /**
     * Ação, registro e payload prontos para executar — ou o erro (JSON) para o agente corrigir.
     *
     * @return array{0: ScreenAction, 1: string|null, 2: array<string, mixed>}|string
     */
    private function prepare(Request $request): array|string
    {
        $key = md5(json_encode([$request['action'] ?? null, $request['record_id'] ?? null, $request['payload'] ?? null]) ?: '');

        return $this->prepared[$key] ??= $this->resolve($request);
    }

    /**
     * @return array{0: ScreenAction, 1: string|null, 2: array<string, mixed>}|string
     */
    private function resolve(Request $request): array|string
    {
        $action = $this->findAction((string) $request->string('action'));

        if ($action === null) {
            return $this->unknownActionError((string) $request->string('action'));
        }

        $recordId = $this->recordIdFor($action, $request);
        $record = $this->runner()->resolveRecord($action, $recordId);
        $transitions = $record !== null ? ($this->recordSummary($record)['available_transitions'] ?? null) : null;
        $payload = $this->normalizePayload($action, $this->payloadFrom($request), $this->runner()->boundRequest($action, $recordId), $transitions);
        $transitionField = (string) config('ai_assistant.screen_actions.transition_field', 'status');

        if (is_array($transitions) && isset($payload[$transitionField]) && ! in_array($payload[$transitionField], array_column($transitions, 'value'), true)) {
            return $this->json([
                'error' => 'Esta mudança de situação não está disponível para o registro agora.',
                'available_transitions' => $transitions,
            ]);
        }

        $unknown = $this->undeclaredFields($action, $payload, $this->runner()->boundRequest($action, $recordId));

        if ($unknown !== []) {
            return $this->json([
                'error' => 'Campos que esta ação não aceita (a tela descartaria sem gravar): '.implode(', ', $unknown).'.',
                'accepted_fields' => array_values(array_unique(array_map(
                    fn (string $key) => Str::before($key, '.*'),
                    array_keys($this->schemaReader()->rules($action->formRequest, $this->runner()->boundRequest($action, $recordId))),
                ))),
                'hint' => 'Use só campos aceitos (DescribeScreenActionTool). Se a informação couber num campo aceito (ex.: observações), mande nele; senão, não a inclua.',
            ]);
        }

        $outcome = $this->runner()->validate($action, $recordId, $payload);

        if ($outcome->ok) {
            $outcome = $this->runner()->dryRun($action, $recordId, $payload, $this->catalog()->screenModel($this->context->route));
        }

        if (! $outcome->ok) {
            return $this->json(array_filter([
                'error' => $outcome->message,
                'errors' => $outcome->errors,
                'field_errors' => $outcome->fieldErrors ?: null,
                'hint' => 'Corrija o payload (DescribeScreenActionTool mostra os campos; ids via LookupRecordsTool) ou pergunte ao usuário só o que faltar.',
            ]));
        }

        return [$action, $recordId, $payload];
    }

    /**
     * Campos do payload que o FormRequest da ação não declara: a tela os descartaria em silêncio, e o cartão
     * mostraria algo que não será gravado. Só vale para ações com campos declarados.
     *
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function undeclaredFields(ScreenAction $action, array $payload, ?HttpRequest $boundRequest): array
    {
        if ($action->payloadKind() !== 'declared' || $action->formRequest === null) {
            return [];
        }

        $declared = array_map('strval', array_keys($this->schemaReader()->rules($action->formRequest, $boundRequest)));
        $isDeclared = fn (string $path) => collect($declared)->contains(fn (string $key) => $key === $path || str_starts_with($key, $path.'.'));
        $unknown = [];

        foreach ($payload as $field => $value) {
            $field = (string) $field;

            if (! $isDeclared($field)) {
                $unknown[] = $field;

                continue;
            }

            if (is_array($value) && array_is_list($value)) {
                foreach ($value as $item) {
                    foreach (is_array($item) ? array_keys($item) : [] as $child) {
                        $path = "{$field}.*.{$child}";

                        if (! $isDeclared($path) && ! in_array($path, $unknown, true)) {
                            $unknown[] = $path;
                        }
                    }
                }
            }
        }

        return $unknown;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->description('Nome da ação, exatamente como listado nas ações da tela')->required(),
            'record_id' => $schema->string()->description('Id (UUID) do registro alvo. Omitido: registro aberto na tela'),
            'payload' => $schema->object()->description('Campos da ação conforme DescribeScreenActionTool. Vazio para ações sem campos'),
            'summary' => $schema->string()->description('Frase curta em português do que será feito, ex.: "Criar venda para Maria Silva com 2 itens"')->required(),
        ];
    }
}
