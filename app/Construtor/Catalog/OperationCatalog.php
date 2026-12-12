<?php

namespace App\Construtor\Catalog;

use App\Construtor\Catalog\Operations\AvailabilityCheckOperation;
use App\Construtor\Catalog\Operations\CommercialDocumentsListOperation;
use App\Construtor\Catalog\Operations\FinancialTitlesListOperation;
use App\Construtor\Catalog\Operations\NavigateRecordOperation;
use App\Construtor\Catalog\Operations\PartnersCreateOperation;
use App\Construtor\Catalog\Operations\PartnersListOperation;
use App\Construtor\Catalog\Operations\ProductsListOperation;
use App\Construtor\Catalog\Operations\StockBalancesListOperation;
use App\Models\ConstrutorConnection;

class OperationCatalog
{
    /**
     * @return array<string, OperationDefinition>
     */
    public static function internal(): array
    {
        return [
            'partners.list' => PartnersListOperation::definition(),
            'partners.create' => PartnersCreateOperation::definition(),
            'products.list' => ProductsListOperation::definition(),
            'commercial_documents.list' => CommercialDocumentsListOperation::definition(),
            'financial_titles.list' => FinancialTitlesListOperation::definition(),
            'stock.balances.list' => StockBalancesListOperation::definition(),
            'navigate.record' => NavigateRecordOperation::definition(),
            'availability.check' => AvailabilityCheckOperation::definition(),
        ];
    }

    /**
     * @return array<string, OperationDefinition>
     */
    public static function all(): array
    {
        return array_merge(self::internal(), self::external());
    }

    /**
     * @return array<string, OperationDefinition>
     */
    public static function external(): array
    {
        $operations = [];

        ConstrutorConnection::query()
            ->where('is_active', true)
            ->get()
            ->each(function (ConstrutorConnection $connection) use (&$operations): void {
                foreach ($connection->allowed_operations ?? [] as $operation) {
                    $key = 'external.'.$connection->id.'.'.($operation['name'] ?? 'unknown');
                    $operations[$key] = OperationDefinition::external(
                        operation: $key,
                        connectionId: $connection->id,
                        name: $operation['name'] ?? $key,
                        description: $operation['description'] ?? 'Operação externa',
                        method: strtoupper($operation['method'] ?? 'GET'),
                        path: $operation['path'] ?? '/',
                        permission: 'construtor.connections.manage',
                        filters: $operation['filters'] ?? [],
                        responseFields: $operation['response_fields'] ?? [],
                        requiresConfirmation: (bool) ($operation['requires_confirmation'] ?? false),
                    );
                }
            });

        return $operations;
    }

    public static function find(string $operation): ?OperationDefinition
    {
        return self::all()[$operation] ?? null;
    }

    /**
     * @return list<OperationDefinition>
     */
    public static function forOperations(array $operationKeys): array
    {
        $all = self::all();

        return collect($operationKeys)
            ->map(fn (string $key) => $all[$key] ?? null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public static function operationKeys(): array
    {
        return array_keys(self::all());
    }
}
