<?php

namespace App\Construtor\Runtime;

use App\Construtor\Binding\BindingParser;
use App\Construtor\Catalog\Contracts\AggregatableOperationHandler;
use App\Construtor\Catalog\Contracts\OperationHandler;
use App\Construtor\Catalog\OperationCatalog;
use App\Models\ConstrutorConnection;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class RuntimeExecutor
{
    public function __construct(
        private readonly ExternalHttpExecutor $externalHttpExecutor,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $context
     */
    public function query(
        User $user,
        string $operation,
        array $filters = [],
        array $params = [],
        array $context = [],
        int $page = 1,
        int $perPage = 15,
    ): array {
        $definition = OperationCatalog::find($operation);

        if ($definition === null) {
            throw new \InvalidArgumentException('Operação não encontrada.');
        }

        if (! $user->can($definition->permission)) {
            throw new AuthorizationException('Você não possui permissão para visualizar essas informações.');
        }

        $filters = BindingParser::resolveArray($filters, $context);
        $params = BindingParser::resolveArray($params, $context);

        if ($definition->connectionId !== null) {
            if (! $user->can('construtor.connections.manage')) {
                throw new AuthorizationException('Você não possui permissão para usar conexões externas.');
            }

            $connection = ConstrutorConnection::query()->findOrFail($definition->connectionId);

            return $this->externalHttpExecutor->execute($definition, $connection, $filters, $params);
        }

        /** @var class-string<OperationHandler> $handler */
        $handler = $definition->handler;
        $handlerInstance = app($handler);

        $aggregate = $params['aggregate'] ?? null;

        if (is_array($aggregate) && $handlerInstance instanceof AggregatableOperationHandler) {
            $value = $handlerInstance->aggregate(
                $user,
                $filters,
                $params,
                (string) ($aggregate['type'] ?? 'count'),
                isset($aggregate['field']) ? (string) $aggregate['field'] : null,
            );

            return [
                'data' => [],
                'meta' => [
                    'total' => $value,
                    'aggregate_value' => $value,
                    'aggregate_type' => $aggregate['type'] ?? 'count',
                ],
            ];
        }

        return $handlerInstance->execute($user, $filters, $params, $page, $perPage);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $context
     */
    public function action(User $user, string $operation, array $params = [], array $context = []): array
    {
        $definition = OperationCatalog::find($operation);

        if ($definition === null || $definition->kind !== 'action') {
            throw new \InvalidArgumentException('Ação não encontrada.');
        }

        if (! $user->can($definition->permission)) {
            throw new AuthorizationException('Você não possui permissão para executar esta ação.');
        }

        $params = BindingParser::resolveArray($params, $context);

        /** @var class-string<OperationHandler> $handler */
        $handler = $definition->handler;

        return app($handler)->execute($user, [], $params);
    }
}
