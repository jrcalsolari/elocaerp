<?php

namespace App\Construtor\Catalog\Operations;

use App\Construtor\Catalog\Contracts\OperationHandler;
use App\Construtor\Catalog\OperationDefinition;
use App\Models\User;
use App\Services\Commercial\AvailabilityService;

class AvailabilityCheckOperation implements OperationHandler
{
    public static function definition(): OperationDefinition
    {
        return OperationDefinition::action(
            operation: 'availability.check',
            description: 'Verifica disponibilidade de produtos para um período',
            handler: self::class,
            permission: 'products.view',
            filters: ['product_id', 'start_date', 'end_date', 'quantity'],
            responseFields: [
                'available' => 'boolean',
                'message' => 'string',
            ],
            requiresConfirmation: false,
        );
    }

    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array
    {
        $payload = array_merge($filters, $params);

        $result = app(AvailabilityService::class)->check(
            (string) ($payload['product_id'] ?? ''),
            (string) ($payload['start_date'] ?? now()->toDateString()),
            (string) ($payload['end_date'] ?? now()->addDay()->toDateString()),
        );

        return [
            'available' => $result['available'],
            'message' => $result['available']
                ? 'Produto disponível no período informado.'
                : 'Produto indisponível no período informado.',
        ];
    }
}
