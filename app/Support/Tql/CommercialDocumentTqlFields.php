<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentType;

class CommercialDocumentTqlFields
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return self::baseDefinitions();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    /**
     * @param  list<string>|array<int, string>  $types
     */
    public static function forReportTypes(array $types): array
    {
        $first = $types[0] ?? null;
        $type = is_string($first) ? CommercialDocumentType::tryFrom($first) : null;

        return self::forListContext($type);
    }

    public static function labelsForReportTypes(array $types): array
    {
        $first = $types[0] ?? null;
        $type = is_string($first) ? CommercialDocumentType::tryFrom($first) : null;

        return self::labelsForListContext($type);
    }

    public static function forListContext(?CommercialDocumentType $type = null): array
    {
        $fields = self::baseDefinitions();

        if ($type !== null) {
            unset($fields['type']);
        }

        $partyFields = self::partyFieldDefinitions();
        $include = self::partyKeysForType($type);

        foreach ($partyFields as $key => $def) {
            if (in_array($key, $include, true)) {
                $fields[$key] = $def;
            }
        }

        if ($type !== null && ! self::usesWarehouse($type)) {
            unset($fields['warehouse']);
        }

        if ($type !== null && ! self::usesSalesChannel($type)) {
            unset($fields['sales_channel']);
        }

        if ($type !== null && ! self::usesRentalDates($type)) {
            unset($fields['start_date'], $fields['end_date']);
        }

        if ($type !== null && ! self::usesValidUntil($type)) {
            unset($fields['valid_until']);
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return self::baseLabels();
    }

    /**
     * @return array<string, string>
     */
    public static function labelsForListContext(?CommercialDocumentType $type = null): array
    {
        $labels = self::baseLabels();
        $labels = array_merge($labels, self::partyLabels());

        if ($type !== null) {
            unset($labels['type']);
        }

        $include = self::partyKeysForType($type);
        foreach (array_keys(self::partyFieldDefinitions()) as $key) {
            if (! in_array($key, $include, true)) {
                unset($labels[$key]);
            }
        }

        if ($type !== null && ! self::usesWarehouse($type)) {
            unset($labels['warehouse']);
        }

        if ($type !== null && ! self::usesSalesChannel($type)) {
            unset($labels['sales_channel']);
        }

        if ($type !== null && ! self::usesRentalDates($type)) {
            unset($labels['start_date'], $labels['end_date']);
        }

        if ($type !== null && ! self::usesValidUntil($type)) {
            unset($labels['valid_until']);
        }

        return $labels;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function baseDefinitions(): array
    {
        return [
            'number' => ['column' => 'number', 'kind' => 'text'],
            'type' => ['column' => 'type', 'kind' => 'select'],
            'status' => ['column' => 'status', 'kind' => 'select'],
            'branch' => ['column' => 'branch_id', 'kind' => 'relation', 'lookupEntity' => 'branches'],
            'warehouse' => ['column' => 'warehouse_id', 'kind' => 'relation', 'lookupEntity' => 'warehouses'],
            'subtotal' => ['column' => 'subtotal', 'kind' => 'number'],
            'discount' => ['column' => 'discount', 'kind' => 'number'],
            'freight_amount' => ['column' => 'freight_amount', 'kind' => 'number'],
            'total' => ['column' => 'total', 'kind' => 'number'],
            'issue_date' => ['column' => 'issue_date', 'kind' => 'date'],
            'start_date' => ['column' => 'start_date', 'kind' => 'date'],
            'end_date' => ['column' => 'end_date', 'kind' => 'date'],
            'valid_until' => ['column' => 'valid_until', 'kind' => 'date'],
            'sales_channel' => ['column' => 'sales_channel_id', 'kind' => 'relation'],
            'cost_center' => ['column' => 'cost_center_id', 'kind' => 'relation', 'lookupEntity' => 'costCenters'],
            'price_table' => ['column' => 'price_table_id', 'kind' => 'relation'],
            'notes' => ['column' => 'notes', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
            'updated_at' => ['column' => 'updated_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function baseLabels(): array
    {
        return [
            'number' => 'Número',
            'type' => 'Tipo',
            'status' => 'Situação',
            'branch' => 'Filial',
            'warehouse' => 'Depósito',
            'subtotal' => 'Subtotal',
            'discount' => 'Desconto',
            'freight_amount' => 'Frete',
            'total' => 'Total',
            'issue_date' => 'Emissão',
            'start_date' => 'Início',
            'end_date' => 'Fim',
            'valid_until' => 'Validade',
            'sales_channel' => 'Canal de venda',
            'cost_center' => 'Centro de custo',
            'price_table' => 'Tabela de preço',
            'notes' => 'Observações',
            'created_at' => 'Cadastrado em',
            'updated_at' => 'Atualizado em',
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function partyFieldDefinitions(): array
    {
        return [
            'customer' => [
                'column' => 'partner_id',
                'kind' => 'party',
                'roles' => ['customer', 'client'],
                'lookupEntity' => 'clients',
            ],
            'salesperson' => [
                'column' => 'partner_id',
                'kind' => 'party',
                'roles' => ['salesperson'],
                'lookupEntity' => 'representatives',
            ],
            'supplier' => [
                'column' => 'partner_id',
                'kind' => 'party',
                'roles' => ['supplier', 'vendor'],
                'lookupEntity' => 'suppliers',
            ],
            'carrier' => [
                'column' => 'partner_id',
                'kind' => 'party',
                'roles' => ['carrier'],
                'lookupEntity' => 'carriers',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function partyLabels(): array
    {
        return [
            'customer' => 'Cliente',
            'salesperson' => 'Vendedor',
            'supplier' => 'Fornecedor',
            'carrier' => 'Transportadora',
        ];
    }

    /**
     * @return list<string>
     */
    private static function partyKeysForType(?CommercialDocumentType $type): array
    {
        if ($type === null) {
            return ['customer', 'salesperson', 'supplier', 'carrier'];
        }

        return match ($type) {
            CommercialDocumentType::PurchaseOrder,
            CommercialDocumentType::PurchaseQuote => ['supplier'],
            CommercialDocumentType::Sale,
            CommercialDocumentType::SaleReturn,
            CommercialDocumentType::Quotation,
            CommercialDocumentType::Proposal,
            CommercialDocumentType::Negotiation,
            CommercialDocumentType::Rental,
            CommercialDocumentType::ServiceOrder,
            CommercialDocumentType::Ticket => ['customer', 'salesperson'],
            default => ['customer'],
        };
    }

    private static function usesWarehouse(CommercialDocumentType $type): bool
    {
        return in_array($type, [
            CommercialDocumentType::Sale,
            CommercialDocumentType::PurchaseOrder,
            CommercialDocumentType::Rental,
            CommercialDocumentType::SaleReturn,
        ], true);
    }

    private static function usesSalesChannel(CommercialDocumentType $type): bool
    {
        return in_array($type, [
            CommercialDocumentType::Sale,
            CommercialDocumentType::Quotation,
            CommercialDocumentType::Proposal,
            CommercialDocumentType::Negotiation,
            CommercialDocumentType::Rental,
        ], true);
    }

    private static function usesRentalDates(CommercialDocumentType $type): bool
    {
        return $type === CommercialDocumentType::Rental;
    }

    private static function usesValidUntil(CommercialDocumentType $type): bool
    {
        return in_array($type, [
            CommercialDocumentType::Quotation,
            CommercialDocumentType::Proposal,
            CommercialDocumentType::Negotiation,
        ], true);
    }
}
