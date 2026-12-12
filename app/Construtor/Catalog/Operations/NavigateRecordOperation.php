<?php

namespace App\Construtor\Catalog\Operations;

use App\Construtor\Catalog\Contracts\OperationHandler;
use App\Construtor\Catalog\OperationDefinition;
use App\Models\User;

class NavigateRecordOperation implements OperationHandler
{
    public static function definition(): OperationDefinition
    {
        return OperationDefinition::action(
            operation: 'navigate.record',
            description: 'Abre o detalhe de um registro em uma tela existente do ERP',
            handler: self::class,
            permission: 'construtor.use',
            responseFields: [
                'url' => 'string',
            ],
            params: [
                'route' => 'string (rota permitida, ex.: partners.show)',
                'id' => 'uuid ({{row.id}})',
            ],
        );
    }

    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array
    {
        $route = (string) ($params['route'] ?? '');
        $id = (string) ($params['id'] ?? '');

        if ($route === '' || $id === '') {
            throw new \InvalidArgumentException('Rota ou registro inválido.');
        }

        if (! in_array($route, config('construtor.allowed_navigate_routes', []), true)) {
            throw new \InvalidArgumentException('Navegação não permitida para esta tela.');
        }

        $paramMap = config('construtor.navigate_route_params', []);
        $paramName = $paramMap[$route] ?? null;

        if ($paramName !== null && $id === '') {
            throw new \InvalidArgumentException('Registro inválido para navegação.');
        }

        $url = $paramName !== null
            ? route($route, [$paramName => $id])
            : route($route);

        return [
            'url' => $url,
        ];
    }
}
