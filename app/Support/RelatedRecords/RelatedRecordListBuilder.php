<?php

namespace App\Support\RelatedRecords;

use App\Enums\CommercialDocumentStatus;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\BillingCycleTqlFields;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\MaintenanceTqlFields;
use App\Support\Tql\ReturnEntryTqlFields;
use App\Support\Tql\ShipmentTqlFields;
use App\Support\Tql\StockBalanceTqlFields;
use App\Support\Tql\StockMovementTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class RelatedRecordListBuilder
{
    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function build(Request $request, SimpleFieldQlService $tql, Builder $query, array $definition): array
    {
        $prefix = (string) $definition['id'];
        $profile = (string) ($definition['profile'] ?? '');
        $config = self::profileConfig($profile, $definition);

        if ($config['use_tql']) {
            $tqlProps = TqlListProps::build(
                $query,
                $request,
                $tql,
                $config['fields'],
                $config['labels'],
                $config['search_columns'],
            );
        } else {
            $filterValues = AppliesEntityListFilters::applySimpleSearch(
                $query,
                $request,
                $config['search_columns'],
            );
            $tqlProps = [
                'tqlSchema' => [],
                'fieldLabels' => [],
                'filterValues' => $filterValues,
            ];
        }

        return [
            "{$prefix}Items" => ListQuery::paginate(
                $query,
                $request,
                $config['sortable'],
                $config['default_sort'],
                $config['default_direction'],
                $config['per_page'],
            ),
            "{$prefix}Filters" => ListQuery::filters($request, $tqlProps['filterValues']),
            "{$prefix}TqlSchema" => $tqlProps['tqlSchema'],
            "{$prefix}FieldLabels" => $tqlProps['fieldLabels'],
            "{$prefix}Show" => $definition['show'] ?? null,
            "{$prefix}Profile" => $profile,
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{
     *     use_tql: bool,
     *     fields: array<string, mixed>,
     *     labels: array<string, string>,
     *     search_columns: list<string>,
     *     sortable: list<string>,
     *     default_sort: string,
     *     default_direction: string,
     *     per_page: int|null
     * }
     */
    private static function profileConfig(string $profile, array $definition): array
    {
        return match ($profile) {
            'commercial_document' => self::commercialDocumentConfig($definition),
            'financial_title' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichFinancialTitleFields(FinancialTitleTqlFields::definitions()),
                'labels' => FinancialTitleTqlFields::labels(),
                'search_columns' => ['description', 'number'],
                'sortable' => ['description', 'amount', 'due_date', 'status', 'created_at'],
                'default_sort' => 'due_date',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'fiscal_document' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichFiscalDocumentFields(FiscalDocumentTqlFields::definitions()),
                'labels' => FiscalDocumentTqlFields::labels(),
                'search_columns' => ['number', 'access_key'],
                'sortable' => ['number', 'type', 'status', 'issue_date', 'total', 'created_at'],
                'default_sort' => 'created_at',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'billing_cycle' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichBillingCycleFields(BillingCycleTqlFields::definitions()),
                'labels' => BillingCycleTqlFields::labels(),
                'search_columns' => [],
                'sortable' => ['cycle_number', 'period_start', 'period_end', 'due_date', 'amount', 'status'],
                'default_sort' => 'due_date',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'shipment' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichShipmentFields(ShipmentTqlFields::definitions()),
                'labels' => ShipmentTqlFields::labels(),
                'search_columns' => [],
                'sortable' => ['status', 'scheduled_date', 'occurred_at', 'created_at'],
                'default_sort' => 'created_at',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'return' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichReturnEntryFields(ReturnEntryTqlFields::definitions()),
                'labels' => ReturnEntryTqlFields::labels(),
                'search_columns' => [],
                'sortable' => ['status', 'scheduled_date', 'occurred_at', 'created_at'],
                'default_sort' => 'created_at',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'inspection' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichInspectionFields(InspectionTqlFields::definitions()),
                'labels' => InspectionTqlFields::labels(),
                'search_columns' => ['notes'],
                'sortable' => ['status', 'inspected_at', 'created_at'],
                'default_sort' => 'inspected_at',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'maintenance' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichMaintenanceFields(MaintenanceTqlFields::definitions()),
                'labels' => MaintenanceTqlFields::labels(),
                'search_columns' => ['description'],
                'sortable' => ['type', 'status', 'started_at', 'completed_at', 'cost', 'created_at'],
                'default_sort' => 'started_at',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'stock_movement' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichStockMovementFields(StockMovementTqlFields::definitions()),
                'labels' => StockMovementTqlFields::labels(),
                'search_columns' => ['notes'],
                'sortable' => ['type', 'track', 'quantity', 'created_at'],
                'default_sort' => 'created_at',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'stock_balance' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichStockBalanceFields(StockBalanceTqlFields::definitions()),
                'labels' => StockBalanceTqlFields::labels(),
                'search_columns' => [],
                'sortable' => ['quantity', 'reserved_quantity', 'updated_at'],
                'default_sort' => 'updated_at',
                'default_direction' => 'desc',
                'per_page' => null,
            ],
            'operational_commitment' => self::simpleConfig(['commitment_type', 'status', 'start_date', 'end_date', 'quantity', 'created_at'], 'start_date'),
            'movement_item' => self::simpleConfig(['quantity', 'created_at'], 'created_at'),
            'product_supplier' => self::simpleConfig(['supplier_sku', 'cost_price', 'lead_time_days', 'created_at'], 'created_at'),
            'asset_supplier' => [
                'use_tql' => true,
                'fields' => TqlRelationValues::enrichAssetFields(AssetTqlFields::definitions()),
                'labels' => AssetTqlFields::labels(),
                'search_columns' => ['serial_number', 'asset_tag'],
                'sortable' => ['serial_number', 'asset_tag', 'status', 'created_at'],
                'default_sort' => 'serial_number',
                'default_direction' => 'asc',
                'per_page' => null,
            ],
            'price_table_item' => self::simpleConfig(['unit_price', 'min_quantity', 'created_at'], 'created_at'),
            'product_bom' => self::simpleConfig(['quantity', 'created_at'], 'created_at'),
            'damage' => self::simpleConfig(['severity', 'description', 'estimated_cost', 'created_at'], 'created_at'),
            'substitution' => self::simpleConfig(['status', 'substituted_at', 'reason', 'created_at'], 'substituted_at'),
            default => self::simpleConfig(['created_at'], 'created_at'),
        };
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private static function commercialDocumentConfig(array $definition): array
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(CommercialDocumentTqlFields::definitions());
        unset($fields['type']);
        $fields['status']['values'] = collect(CommercialDocumentStatus::cases())
            ->map(fn (CommercialDocumentStatus $status) => ['id' => $status->value, 'name' => $status->label()])
            ->all();

        return [
            'use_tql' => true,
            'fields' => $fields,
            'labels' => CommercialDocumentTqlFields::labels(),
            'search_columns' => ['number'],
            'sortable' => ['number', 'status', 'issue_date', 'total', 'created_at'],
            'default_sort' => 'created_at',
            'default_direction' => 'desc',
            'per_page' => null,
        ];
    }

    /**
     * @param  list<string>  $sortable
     * @return array<string, mixed>
     */
    private static function simpleConfig(array $sortable, string $defaultSort): array
    {
        return [
            'use_tql' => false,
            'fields' => [],
            'labels' => [],
            'search_columns' => [],
            'sortable' => $sortable,
            'default_sort' => $defaultSort,
            'default_direction' => 'desc',
            'per_page' => null,
        ];
    }
}
