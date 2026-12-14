<?php

namespace App\Services\Commercial;

use App\Models\Product;
use App\Services\CustomField\CustomFieldService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\ListQuery;
use App\Support\Tql\ProductTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class AvailabilityMatrixService
{
    public function __construct(
        private readonly AvailabilityInventory $inventory,
        private readonly SimpleFieldQlService $tql,
    ) {}

    /**
     * @return array{
     *     tqlSchema: array,
     *     fieldLabels: array<string, string>,
     *     fields: array<string, array{column: string, kind: string, values?: array}>
     * }
     */
    public function tqlListProps(CustomFieldService $customFields): array
    {
        $fields = $this->productTqlFields($customFields);

        return [
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => $this->productTqlLabels($customFields),
            'fields' => $fields,
        ];
    }

    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    private function productTqlFields(CustomFieldService $customFields): array
    {
        $definitions = ProductTqlFields::definitions();
        unset($definitions['status']);

        return TqlRelationValues::enrichProductFields(
            $customFields->injectTqlFields('product', $definitions),
        );
    }

    /**
     * @return array<string, string>
     */
    private function productTqlLabels(CustomFieldService $customFields): array
    {
        $labels = $customFields->mergeTqlLabels('product', ProductTqlFields::labels());
        unset($labels['status']);

        return $labels;
    }

    /**
     * @return array{
     *     dates: list<string>,
     *     start_date: string,
     *     end_date: string,
     *     requested_end_date: string,
     *     truncated: bool,
     *     max_days: int,
     *     rows: list<array<string, mixed>>,
     *     paginator: LengthAwarePaginator,
     *     summary: array<string, int>,
     *     search: string,
     *     tql: string
     * }
     */
    public function matrix(
        Request $request,
        string $startDate,
        string $endDate,
        CustomFieldService $customFields,
        ?string $warehouseId = null,
        ?string $search = null,
        bool $allProducts = false,
    ): array {
        $dates = $this->inventory->dateRange($startDate, $endDate);
        $resolvedStart = $dates[0];
        $resolvedEnd = $dates[array_key_last($dates)];

        if (filled($search) && ! $request->has('search')) {
            $request->merge(['search' => $search]);
        }

        $fields = $this->productTqlFields($customFields);

        $query = Product::query()
            ->catalogProducts()
            ->where('status', 'active')
            ->orderBy('name');

        $filterValues = AppliesEntityListFilters::apply(
            $query,
            $request,
            $fields,
            $this->tql,
            ['name', 'sku'],
        );

        $catalogQuery = clone $query;

        if ($allProducts) {
            ListQuery::applySort($query, $request, ['name', 'sku'], 'name', 'asc');
            $products = $query->get();
            $perPage = max($products->count(), 1);
            $paginator = new LengthAwarePaginator(
                $products,
                $products->count(),
                $perPage,
                1,
                ['path' => $request->url(), 'query' => $request->query()],
            );
            $catalog = $products;
        } else {
            $paginator = ListQuery::paginate($query, $request, ['name', 'sku'], 'name', 'asc', 20);
            $products = $paginator->getCollection();
            $catalog = $catalogQuery->get();
        }

        $pageIds = array_flip($products->pluck('id')->all());
        $commitments = $this->inventory->commitmentsForProducts($catalog->pluck('id')->all(), $resolvedStart, $resolvedEnd, $warehouseId)
            ->groupBy('product_id');

        $builtRows = [];
        $summary = [
            'products' => $paginator->total(),
            'available' => 0,
            'partial' => 0,
            'unavailable' => 0,
            'at_risk' => 0,
            'untracked' => 0,
        ];

        foreach ($catalog as $product) {
            $includeRow = isset($pageIds[$product->id]);
            $snapshot = $this->inventory->stockSnapshot($product, $warehouseId);
            $productCommitments = $commitments->get($product->id, collect());
            $days = [];
            $tones = [];

            foreach ($dates as $date) {
                $dayCommitments = $productCommitments->filter(
                    fn ($commitment) => $this->inventory->occupiesDate($commitment, $date)
                );
                $cell = $this->inventory->dayCell($snapshot, $dayCommitments, $date);
                $tones[] = $cell['tone'];

                if ($includeRow) {
                    $cell['date'] = $date;
                    $days[] = $cell;
                }
            }

            $rowTone = $this->rowTone($tones);
            $summary[$rowTone] = ($summary[$rowTone] ?? 0) + 1;

            if (! $includeRow) {
                continue;
            }

            $builtRows[$product->id] = [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'control_mode' => $product->control_mode?->value ?? $product->control_mode,
                'tracks_stock' => $snapshot['tracks_stock'],
                'kind' => $snapshot['kind'],
                'stock' => $snapshot['tracks_stock'] ? $this->inventory->qty((float) $snapshot['stock']) : null,
                'with_client' => isset($snapshot['with_client']) ? $this->inventory->qty((float) $snapshot['with_client']) : null,
                'awaiting_inspection' => $this->inventory->qty((float) ($snapshot['awaiting_inspection'] ?? 0)),
                'tone' => $rowTone,
                'days' => $days,
            ];
        }

        $rows = [];

        foreach ($products as $product) {
            if (isset($builtRows[$product->id])) {
                $rows[] = $builtRows[$product->id];
            }
        }

        return [
            'dates' => $dates,
            'start_date' => $resolvedStart,
            'end_date' => $resolvedEnd,
            'requested_end_date' => $endDate,
            'truncated' => $this->inventory->rangeIsTruncated($startDate, $endDate),
            'max_days' => AvailabilityInventory::MAX_RANGE_DAYS,
            'rows' => $rows,
            'paginator' => $paginator,
            'summary' => $summary,
            'search' => $filterValues['search'],
            'tql' => $filterValues['tql'],
        ];
    }

    /**
     * @param  list<string>  $tones
     */
    private function rowTone(array $tones): string
    {
        if (in_array('untracked', $tones, true)) {
            return 'untracked';
        }

        if (in_array('at_risk', $tones, true)) {
            return 'at_risk';
        }

        if (in_array('unavailable', $tones, true)) {
            return 'unavailable';
        }

        if (in_array('projected', $tones, true) || in_array('partial', $tones, true)) {
            return 'partial';
        }

        return 'available';
    }
}
