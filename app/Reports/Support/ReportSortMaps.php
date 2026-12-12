<?php

namespace App\Reports\Support;

use App\Reports\ReportDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ReportSortMaps
{
    /**
     * @return array<string, string|callable(Builder, 'asc'|'desc'): void>
     */
    public static function for(ReportDefinition $definition): array
    {
        return match ($definition->engine) {
            'partner' => [
                'name' => 'name',
                'document' => 'document',
                'email' => 'email',
                'phone' => 'phone',
                'status' => 'status',
                'birth_date' => 'birth_date',
                'created_at' => 'created_at',
                'legal_name' => 'legal_name',
                'trade_name' => 'trade_name',
            ],
            'product' => [
                'sku' => 'sku',
                'name' => 'name',
                'sale_price' => 'sale_price',
                'cost_price' => 'cost_price',
                'status' => 'status',
                'gtin' => 'gtin',
                'created_at' => 'created_at',
            ],
            'asset' => [
                'serial_number' => 'serial_number',
                'asset_tag' => 'asset_tag',
                'status' => 'status',
                'created_at' => 'created_at',
            ],
            'commercial_document' => [
                'number' => 'number',
                'issue_date' => 'issue_date',
                'total' => 'total',
                'subtotal' => 'subtotal',
                'discount' => 'discount',
                'status' => 'status',
                'valid_until' => 'valid_until',
                'start_date' => 'start_date',
                'end_date' => 'end_date',
                'created_at' => 'created_at',
                'branch' => 'branch_id',
            ],
            'commercial_line' => [
                'quantity' => 'quantity',
                'unit_price' => 'unit_price',
                'total' => 'total',
            ],
            'financial' => self::financial($definition),
            'stock' => self::stock($definition),
            'fiscal' => [
                'number' => 'number',
                'issue_date' => 'issue_date',
                'total' => 'total',
                'subtotal' => 'subtotal',
                'tax_total' => 'tax_total',
                'status' => 'status',
                'created_at' => 'created_at',
            ],
            'activity' => [
                'occurred_at' => 'created_at',
                'user' => 'causer_id',
                'event' => 'event',
            ],
            'commission' => [
                'number' => 'number',
                'issue_date' => 'issue_date',
                'total' => 'total',
                'status' => 'status',
            ],
            'equipment' => [
                'issue_date' => 'issue_date',
                'status' => 'status',
                'number' => 'number',
                'document_number' => 'number',
            ],
            'status_time', 'ticket_stage_time' => [
                'status' => 'status',
                'entered_at' => 'entered_at',
                'exited_at' => 'exited_at',
            ],
            'operational_return' => [
                'return_date' => 'occurred_at',
                'status' => 'status',
            ],
            'operational_shipment' => [
                'shipped_at' => 'occurred_at',
                'status' => 'status',
                'number' => 'number',
            ],
            'inspection' => [
                'inspected_at' => 'occurred_at',
                'status' => 'status',
            ],
            'commitment' => [
                'start_date' => 'start_date',
                'end_date' => 'end_date',
                'quantity' => 'quantity',
                'status' => 'status',
            ],
            'billing_cycle' => [
                'cycle_number' => 'cycle_number',
                'period_start' => 'period_start',
                'period_end' => 'period_end',
                'due_date' => 'due_date',
                'amount' => 'amount',
                'status' => 'status',
            ],
            'bank_slip' => [
                'our_number' => 'bank_slips.our_number',
                'due_date' => 'financial_titles.due_date',
                'amount' => 'financial_titles.amount',
                'status' => 'bank_slips.status',
            ],
            default => [],
        };
    }

    /**
     * @return array<string, string|callable(Builder, 'asc'|'desc'): void>
     */
    private static function financial(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', '');

        if ($preset === 'baixas') {
            return [
                'settled_at' => 'settled_at',
                'amount' => 'amount',
            ];
        }

        return [
            'description' => 'description',
            'due_date' => 'due_date',
            'issue_date' => 'issue_date',
            'amount' => 'amount',
            'paid_amount' => 'paid_amount',
            'status' => 'status',
            'created_at' => 'created_at',
        ];
    }

    /**
     * @return array<string, string|callable(Builder, 'asc'|'desc'): void>
     */
    private static function stock(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', 'saldo');

        if (in_array($preset, ['movimentacoes', 'transferencias'], true)) {
            return [
                'date' => 'created_at',
                'quantity' => 'quantity',
                'type' => 'type',
            ];
        }

        if ($preset === 'inventario') {
            return [
                'quantity' => 'quantity',
            ];
        }

        return [
            'sku' => 'product_id',
            'quantity' => 'quantity',
        ];
    }
}
