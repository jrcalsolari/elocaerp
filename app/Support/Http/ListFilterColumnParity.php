<?php

namespace App\Support\Http;

use App\Support\Export\FinancialTitleListExportColumns;
use App\Support\Export\ModuleListExportRegistrar;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\ListCommercialDocumentTqlFields;
use App\Support\Tql\OperationalCommitmentTqlFields;
use App\Support\Tql\ReturnEntryTqlFields;
use App\Support\Tql\ShipmentTqlFields;
use App\Support\Tql\StockBalanceTqlFields;
use App\Support\Tql\StockMovementTqlFields;

final class ListFilterColumnParity
{
    /** Colunas só de export/UI derivadas — não exigem campo TQL homônimo. */
    private const COLUMN_ONLY_ALLOWLIST = [
        'balance',
        'paid_amount',
        'doc_commercial_number',
        'doc_commercial_total',
        'fiscal_number',
        'partner_document',
        'partner_email',
        'partner_phone',
        'gross_amount',
        'withholding_amount',
        'interest_amount',
        'discount_amount',
        'returnEntry',
        'shipment',
        'title',
        'financial_account',
        'payment_method',
        'bank',
        'available_quantity',
        'occurred_at',
        'shipped_at',
        'returned_at',
        'inspected_at',
    ];

    private const COLUMN_ONLY_PREFIXES = [
        'partner_',
    ];

    /**
     * @return list<array{module: string, column: string, message: string}>
     */
    public static function gaps(): array
    {
        $gaps = [];

        foreach (ModuleListExportRegistrar::commercialDocumentExportDefinitions() as $definition) {
            $tqlKeys = array_keys(ListCommercialDocumentTqlFields::definitions($definition['type']));
            foreach ($definition['columns'] as $column) {
                $key = $column['key'];
                if (self::isColumnOnly($key)) {
                    continue;
                }
                if (! in_array($key, $tqlKeys, true)) {
                    $gaps[] = [
                        'module' => $definition['key'],
                        'column' => $key,
                        'message' => "Export column «{$key}» missing from TQL for {$definition['type']->value}",
                    ];
                }
            }
        }

        $financialExportKeys = array_column(FinancialTitleListExportColumns::definitions(), 'key');
        $financialTqlKeys = array_keys(FinancialTitleTqlFields::definitions());
        foreach ($financialExportKeys as $key) {
            if (self::isColumnOnly($key)) {
                continue;
            }
            if (! in_array($key, $financialTqlKeys, true)) {
                $gaps[] = [
                    'module' => 'financial-titles',
                    'column' => $key,
                    'message' => "Financial export column «{$key}» missing from FinancialTitleTqlFields",
                ];
            }
        }

        $operationSpecs = [
            'operation-shipments' => [
                'columns' => ['status', 'document', 'warehouse', 'branch', 'carrier', 'scheduled_date', 'shipped_at', 'created_at'],
                'tql' => ShipmentTqlFields::definitions(),
            ],
            'operation-rental-returns' => [
                'columns' => ['status', 'document', 'shipment', 'warehouse', 'returned_at', 'created_at'],
                'tql' => ReturnEntryTqlFields::definitions(),
            ],
            'operation-commitments' => [
                'columns' => ['status', 'commitment_type', 'document', 'product', 'asset', 'start_date', 'end_date', 'quantity', 'created_at'],
                'tql' => OperationalCommitmentTqlFields::definitions(),
            ],
            'operation-inspections' => [
                'columns' => ['status', 'returnEntry', 'asset', 'inspector', 'inspected_at', 'created_at'],
                'tql' => InspectionTqlFields::definitions(),
            ],
            'stock-balances' => [
                'columns' => ['product', 'warehouse', 'quantity', 'reserved_quantity', 'updated_at'],
                'tql' => StockBalanceTqlFields::definitions(),
            ],
            'stock-movements' => [
                'columns' => ['track', 'type', 'product', 'asset', 'warehouse', 'destinationWarehouse', 'quantity', 'balance_after', 'created_at'],
                'tql' => StockMovementTqlFields::definitions(),
            ],
        ];

        foreach ($operationSpecs as $module => $spec) {
            $tqlKeys = array_keys($spec['tql']);
            foreach ($spec['columns'] as $key) {
                if (self::isColumnOnly($key)) {
                    continue;
                }
                if (! in_array($key, $tqlKeys, true)) {
                    $gaps[] = [
                        'module' => $module,
                        'column' => $key,
                        'message' => "Export column «{$key}» missing from TQL ({$module})",
                    ];
                }
            }
        }

        return $gaps;
    }

    public static function isColumnOnly(string $key): bool
    {
        if (in_array($key, self::COLUMN_ONLY_ALLOWLIST, true)) {
            return true;
        }

        foreach (self::COLUMN_ONLY_PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{module: string, column: string, message: string}>
     */
    public static function commercialDocumentGaps(): array
    {
        return array_values(array_filter(
            self::gaps(),
            fn (array $gap) => str_starts_with($gap['module'], 'commercial-')
                || str_starts_with($gap['module'], 'operation-')
                || $gap['module'] === 'fiscal-contracts',
        ));
    }
}
