<?php

namespace App\Services\Integrations\Inbound;

use App\Ai\Runtime\FormRequestRunner;
use App\Enums\InboundWebhookDeliveryStatus;
use App\Enums\InboundWebhookOperationMode;
use App\Models\InboundWebhook;
use App\Models\User;
use App\Services\Integrations\Inbound\Exceptions\InboundActionFailedException;
use App\Services\Integrations\Inbound\Exceptions\InboundRecordLockedException;
use App\Services\Integrations\Inbound\Exceptions\InboundValidationException;
use App\Services\Integrations\Inbound\Targets\InboundTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Núcleo do webhook de entrada. Um evento passa pela condição geral e vira um plano de ações
 * (destino principal + ações condicionais); cada ação faz vínculo de ID → criar ou atualizar → de/para →
 * validação do destino → gravação pelo serviço de domínio → vínculo do ID externo.
 *
 * O evento é atômico: se uma ação falha, todas as gravações do evento são desfeitas. Ação bloqueada pela
 * situação do registro ou ignorada pelo modo de operação não derruba as demais.
 *
 * A simulação (dry-run) nunca chama os serviços, para não disparar efeitos colaterais (estoque, NF-e,
 * e-mails) de um teste; referências a registros de ações anteriores aparecem como marcador.
 */
class InboundWebhookProcessor
{
    public function __construct(
        private readonly InboundTargetRegistry $targets,
        private readonly InboundFilterEvaluator $filters,
        private readonly InboundRouteResolver $routes,
        private readonly InboundPayloadMapper $mapper,
        private readonly InboundRecordLinkService $links,
        private readonly PayloadPathResolver $paths,
        private readonly FormRequestRunner $formRequests,
    ) {}

    /**
     * @param  array<mixed>  $payload
     */
    public function process(InboundWebhook $webhook, array $payload, ?string $deliveryId = null, bool $dryRun = false): InboundProcessOutcome
    {
        $filter = $this->filters->evaluate($webhook->filter_rules, $payload);
        if (! $filter['passes']) {
            return new InboundProcessOutcome(
                InboundWebhookDeliveryStatus::Filtered,
                'Ignorado pela condição geral: '.InboundFilterEvaluator::describe((array) $filter['failed_rule']),
            );
        }

        $plan = $this->routes->plan($webhook, $payload);
        if ($plan === []) {
            return new InboundProcessOutcome(
                InboundWebhookDeliveryStatus::Filtered,
                'Nenhuma ação condicional atendeu ao evento; nada foi gravado.',
            );
        }

        $actingUser = $this->actingUser($webhook);
        if ($actingUser === null) {
            return new InboundProcessOutcome(InboundWebhookDeliveryStatus::Failed, 'Nenhum usuário executor disponível para gravar.');
        }

        $previousUser = Auth::user();
        Auth::setUser($actingUser);

        try {
            return $this->summarize($this->runPlan($webhook, $plan, $payload, $actingUser, $deliveryId, $dryRun));
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetUser();
            }
        }
    }

    /**
     * Executa as ações em ordem, numa transação só; uma falha desfaz o evento inteiro.
     *
     * @param  list<InboundRoute>  $plan
     * @param  array<mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function runPlan(InboundWebhook $webhook, array $plan, array $payload, User $actingUser, ?string $deliveryId, bool $dryRun): array
    {
        $execute = function () use ($webhook, $plan, $payload, $actingUser, $deliveryId, $dryRun): array {
            $results = [];
            $outputs = [];

            foreach ($plan as $route) {
                $context = new InboundMappingContext($payload, $webhook->source_system, $actingUser, actions: $outputs);
                $result = $this->runAction($webhook, $route, $context, $deliveryId, $dryRun);
                $results[] = $result;

                if ($result['status'] === InboundWebhookDeliveryStatus::Failed->value) {
                    throw new InboundActionFailedException($results);
                }

                if ($result['output'] !== null) {
                    $outputs[$route->key] = $result['output'];
                }
            }

            return $results;
        };

        try {
            return $dryRun ? $execute() : DB::transaction($execute);
        } catch (InboundActionFailedException $exception) {
            return array_map(fn (array $result) => $result['status'] === InboundWebhookDeliveryStatus::Succeeded->value && ! $dryRun
                ? array_merge($result, ['records' => [], 'message' => 'Desfeito: outra ação do evento falhou.', 'rolled_back' => true])
                : $result, $exception->results);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function runAction(InboundWebhook $webhook, InboundRoute $route, InboundMappingContext $context, ?string $deliveryId, bool $dryRun): array
    {
        $target = $this->targets->find($route->targetKey);
        if ($target === null) {
            return $this->result($route, InboundWebhookDeliveryStatus::Failed, 'Destino não configurado ou indisponível.');
        }

        $actingUser = $context->actingUser;
        if ($actingUser === null || ! $actingUser->can($target->permission())) {
            return $this->result(
                $route,
                InboundWebhookDeliveryStatus::Failed,
                'O usuário executor ('.($actingUser?->name ?? '—').") não tem permissão para gravar {$target->label()}.",
            );
        }

        $externalId = $this->externalId($route, $context->payload);
        $link = $this->links->find($webhook->source_system, $target->key(), $externalId);
        $existing = $this->links->resolveRecord($link, $target->modelClass());
        $mode = $route->operationMode;
        $updating = $existing !== null && $mode !== InboundWebhookOperationMode::CreateOnly;

        if (! $updating && $mode === InboundWebhookOperationMode::UpdateOnly) {
            return $this->result(
                $route,
                InboundWebhookDeliveryStatus::Filtered,
                $externalId === null
                    ? 'Modo "só atualizar" precisa do ID externo no payload.'
                    : "ID externo \"{$externalId}\" ainda não tem registro vinculado; ignorado no modo \"só atualizar\".",
            );
        }

        $mapping = $this->mapper->map($route->mapping, $context);
        $data = $this->buildPayload($target, $mapping->data, $existing);

        $preview = [
            'action' => $updating ? 'update' : 'create',
            'target_key' => $target->key(),
            'target_label' => $target->label(),
            'external_id' => $externalId,
            'existing' => $existing !== null ? [
                'id' => (string) $existing->getKey(),
                'label' => $target->recordLabel($existing),
            ] : null,
            'data' => $data,
            'trace' => $mapping->trace,
        ];

        if ($mapping->hasErrors()) {
            return $this->result($route, InboundWebhookDeliveryStatus::Failed, 'Alguns campos não puderam ser convertidos.', errors: $mapping->errors, preview: $preview);
        }

        if ($updating && ($reason = $target->lockReason($existing)) !== null) {
            return $this->result($route, InboundWebhookDeliveryStatus::Locked, $reason, preview: array_merge($preview, ['action' => 'locked']), subject: $existing);
        }

        $validation = $this->formRequests->validate(
            $updating ? $target->updateRequest() : $target->storeRequest(),
            $data,
            $updating ? $target->updateRouteParameter() : null,
            $updating ? $existing : null,
            $target->validationRouteName($updating),
        );

        $errors = $dryRun ? $this->withoutSimulatedReferences($validation['errors'], $mapping->trace, $context) : $validation['errors'];

        if ($errors !== []) {
            return $this->result(
                $route,
                InboundWebhookDeliveryStatus::Failed,
                'O destino recusou os dados: '.Str::limit(collect($errors)->flatten()->first() ?? 'dados inválidos', 200),
                errors: $errors,
                preview: $preview,
            );
        }

        if ($dryRun) {
            $preview['data'] = $validation['valid']
                ? array_merge($validation['data'], $this->forcedAfterValidation($target, $validation['data']))
                : $data;

            return $this->result(
                $route,
                InboundWebhookDeliveryStatus::Succeeded,
                $updating ? 'Seria atualizado.' : 'Seria criado.',
                preview: $preview,
                output: [
                    'id' => $existing !== null ? (string) $existing->getKey() : "«{$route->name}»",
                    'external_id' => $externalId,
                    'action' => $updating ? 'updated' : 'created',
                    'simulated' => $existing === null,
                ],
            );
        }

        $validated = array_merge($validation['data'], $this->forcedAfterValidation($target, $validation['data']));
        $preview['data'] = $validated;

        try {
            $record = DB::transaction(function () use ($target, $validated, $updating, $existing, $webhook, $externalId, $deliveryId) {
                $record = $updating
                    ? $this->update($target, $existing, $validated)
                    : $target->create($validated);

                if ($externalId !== null) {
                    $this->links->remember($webhook, $target->key(), $externalId, $record, $deliveryId);
                }

                return $record;
            });
        } catch (InboundRecordLockedException $exception) {
            return $this->result($route, InboundWebhookDeliveryStatus::Locked, $exception->getMessage(), preview: array_merge($preview, ['action' => 'locked']), subject: $existing);
        } catch (InvalidArgumentException $exception) {
            return $this->result($route, InboundWebhookDeliveryStatus::Failed, $exception->getMessage(), preview: $preview);
        }

        $label = $target->recordLabel($record);

        return $this->result(
            $route,
            InboundWebhookDeliveryStatus::Succeeded,
            ($updating ? 'Atualizado: ' : 'Criado: ').$target->label().' '.$label,
            preview: $preview,
            subject: $record,
            records: [[
                'action' => $updating ? 'updated' : 'created',
                'route' => $route->name,
                'target_key' => $target->key(),
                'target_label' => $target->label(),
                'internal_id' => (string) $record->getKey(),
                'label' => $label,
                'external_id' => $externalId,
                'index_route' => $target->indexRoute(),
            ]],
            output: [
                'id' => (string) $record->getKey(),
                'external_id' => $externalId,
                'action' => $updating ? 'updated' : 'created',
                'label' => $label,
            ],
        );
    }

    /**
     * Junta o resultado das ações: falha de uma derruba o evento; senão vale o que gravou, depois o bloqueio,
     * depois o ignorado.
     *
     * @param  list<array<string, mixed>>  $results
     */
    private function summarize(array $results): InboundProcessOutcome
    {
        $byStatus = collect($results)->groupBy('status');
        $failed = $byStatus->get(InboundWebhookDeliveryStatus::Failed->value)?->first();
        $multiple = count($results) > 1;
        $prefix = fn (array $result) => $multiple ? "{$result['name']}: " : '';
        $actions = array_map(fn (array $result) => array_diff_key($result, ['subject' => true, 'output' => true]), $results);
        $first = $results[0];

        if ($failed !== null) {
            return new InboundProcessOutcome(
                InboundWebhookDeliveryStatus::Failed,
                $prefix($failed).$failed['message'],
                errors: $failed['errors'],
                preview: $failed['preview'],
                actions: $actions,
            );
        }

        $status = match (true) {
            $byStatus->has(InboundWebhookDeliveryStatus::Succeeded->value) => InboundWebhookDeliveryStatus::Succeeded,
            $byStatus->has(InboundWebhookDeliveryStatus::Locked->value) => InboundWebhookDeliveryStatus::Locked,
            default => InboundWebhookDeliveryStatus::Filtered,
        };

        $main = $byStatus->get($status->value)->first();

        return new InboundProcessOutcome(
            $status,
            collect($results)->map(fn (array $result) => $prefix($result).$result['message'])->implode(' · '),
            records: collect($results)->pluck('records')->flatten(1)->values()->all(),
            preview: $main['preview'] !== [] ? $main['preview'] : $first['preview'],
            subject: collect($results)->pluck('subject')->filter()->first(),
            actions: $actions,
        );
    }

    /**
     * Na simulação, registros de ações anteriores ainda não existem: campos que apontam para eles
     * ($actions.<chave>.id) não podem reprovar a validação.
     *
     * @param  array<string, list<string>>  $errors
     * @param  array<string, array<string, mixed>>  $trace
     * @return array<string, list<string>>
     */
    private function withoutSimulatedReferences(array $errors, array $trace, InboundMappingContext $context): array
    {
        $simulated = array_keys(array_filter($context->actions, fn (array $output) => (bool) ($output['simulated'] ?? false)));

        if ($simulated === []) {
            return $errors;
        }

        return array_filter($errors, function (string $field) use ($trace, $simulated): bool {
            $source = (string) ($trace[$field]['source'] ?? '');

            foreach ($simulated as $key) {
                if (str_starts_with($source, '$actions.'.$key.'.')) {
                    return false;
                }
            }

            return true;
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, mixed>  $preview
     * @param  list<array<string, mixed>>  $records
     * @param  array<string, mixed>|null  $output
     * @return array<string, mixed>
     */
    private function result(
        InboundRoute $route,
        InboundWebhookDeliveryStatus $status,
        string $message,
        array $errors = [],
        array $preview = [],
        ?Model $subject = null,
        array $records = [],
        ?array $output = null,
    ): array {
        return [
            'key' => $route->key,
            'name' => $route->name,
            'status' => $status->value,
            'message' => $message,
            'errors' => $errors,
            'preview' => $preview,
            'records' => $records,
            'subject' => $subject,
            'output' => $output,
        ];
    }

    /**
     * Serviços que recusam alterar o registro na situação atual lançam InvalidArgumentException/RuntimeException;
     * na atualização isso é bloqueio pela situação, não erro de dados.
     *
     * @param  array<string, mixed>  $data
     */
    private function update(InboundTarget $target, Model $record, array $data): Model
    {
        try {
            return $target->update($record, $data);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            if ($exception instanceof InboundValidationException) {
                throw $exception;
            }

            throw new InboundRecordLockedException($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * Padrões do destino → mapeado → valores forçados → ajustes do destino.
     *
     * @param  array<string, mixed>  $mapped
     * @return array<string, mixed>
     */
    private function buildPayload(InboundTarget $target, array $mapped, ?Model $existing): array
    {
        $data = $existing === null ? $target->defaults() : [];

        foreach ($mapped as $key => $value) {
            $data[$key] = $value;
        }

        foreach ($target->forcedValues() as $key => $value) {
            $data[$key] = $value;
        }

        return $target->preparePayload($data, $existing);
    }

    /**
     * Valores forçados que o FormRequest não declara (ex.: is_service) continuam valendo após o validated().
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function forcedAfterValidation(InboundTarget $target, array $validated): array
    {
        return array_diff_key($target->forcedValues(), $validated);
    }

    /**
     * @param  array<mixed>  $payload
     */
    public function externalId(InboundRoute $route, array $payload): ?string
    {
        if ($route->externalIdPath === null) {
            return null;
        }

        try {
            $value = $this->paths->get($payload, $route->externalIdPath);
        } catch (Throwable) {
            return null;
        }

        return is_scalar($value) && (string) $value !== '' ? Str::limit((string) $value, 190, '') : null;
    }

    public function actingUser(InboundWebhook $webhook): ?User
    {
        foreach ([$webhook->acting_user_id, $webhook->created_by, config('automation.acting_user_id')] as $candidate) {
            if (filled($candidate) && ($user = User::query()->find($candidate)) !== null) {
                return $user;
            }
        }

        return User::query()->where('is_master', true)->first();
    }
}
