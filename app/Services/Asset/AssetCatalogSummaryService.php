<?php

namespace App\Services\Asset;

use App\Enums\AssetStatus;
use App\Enums\AvailabilityType;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\OperationalCommitment;
use App\Models\Product;
use App\Models\StockBalance;
use App\Support\ProductStockRules;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AssetCatalogSummaryService
{
    /**
     * @return array<string, array{count: int}>
     */
    public function summarize(Builder $baseQuery): array
    {
        return [
            'total' => $this->bucket($baseQuery, static fn (Builder $query) => $query),
            'available' => $this->bucket($baseQuery, static fn (Builder $query) => $query->where('status', AssetStatus::Available->value)),
            'reserved' => $this->bucket($baseQuery, static fn (Builder $query) => $query->where('status', AssetStatus::Reserved->value)),
            'in_use' => $this->bucket($baseQuery, static fn (Builder $query) => $query->whereIn('status', [
                AssetStatus::Allocated->value,
                AssetStatus::WithClient->value,
            ])),
            'maintenance' => $this->bucket($baseQuery, static fn (Builder $query) => $query->where('status', AssetStatus::Maintenance->value)),
            'unavailable' => $this->bucket($baseQuery, static fn (Builder $query) => $query->where('status', AssetStatus::Sold->value)),
        ];
    }

    public function applyCardFilter(Builder $query, ?string $card): void
    {
        if ($card === null || $card === '' || $card === 'total') {
            return;
        }

        match ($card) {
            'available' => $query->where('status', AssetStatus::Available->value),
            'reserved' => $query->where('status', AssetStatus::Reserved->value),
            'in_use' => $query->whereIn('status', [AssetStatus::Allocated->value, AssetStatus::WithClient->value]),
            'maintenance' => $query->where('status', AssetStatus::Maintenance->value),
            'unavailable' => $query->where('status', AssetStatus::Sold->value),
            default => null,
        };
    }

    /**
     * Série de 8 semanas pela data de cadastro.
     * A variação compara a quantidade atual com a que já existia no início do mês.
     *
     * @return array<string, array{series: list<int>, delta: float|null}>
     */
    public function trends(Builder $baseQuery): array
    {
        $weekStart = now()->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(7);
        $weekEnd = now()->copy()->endOfWeek(Carbon::SUNDAY);

        $keys = [];
        $buckets = [];
        $cursor = $weekStart->copy();

        for ($i = 0; $i < 8; $i++) {
            $key = $cursor->toDateString();
            $keys[] = $key;
            $buckets[$key] = [
                'total' => 0,
                'available' => 0,
                'reserved' => 0,
                'in_use' => 0,
                'maintenance' => 0,
                'unavailable' => 0,
            ];
            $cursor->addWeek();
        }

        $query = (clone $baseQuery)->setEagerLoads([])->reorder();
        $query->getQuery()->columns = null;

        $rows = $query
            ->where('assets.created_at', '>=', $weekStart->copy()->startOfDay())
            ->where('assets.created_at', '<=', $weekEnd->copy()->endOfDay())
            ->selectRaw('assets.created_at as created_day')
            ->selectRaw('assets.status as status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('assets.created_at', 'assets.status')
            ->get();

        foreach ($rows as $row) {
            $week = Carbon::parse($row->created_day)->startOfWeek(Carbon::MONDAY)->toDateString();

            if (! isset($buckets[$week])) {
                continue;
            }

            $count = (int) $row->total;
            $card = $this->cardForStatus((string) $row->status);
            $buckets[$week]['total'] += $count;

            if ($card !== null) {
                $buckets[$week][$card] += $count;
            }
        }

        $trends = [];

        foreach (array_keys($buckets[$keys[0]]) as $card) {
            $series = array_map(
                fn (string $key) => $buckets[$key][$card],
                $keys,
            );
            $hasValue = array_sum($series) > 0;

            $trends[$card] = [
                'series' => $hasValue ? $series : [],
                'delta' => $this->fleetDelta($baseQuery, $this->statusesForCard($card)),
            ];
        }

        return $trends;
    }

    /**
     * Gráficos do painel: série diária, categorias e utilização por filial.
     *
     * @return array{
     *     daily: array{categories: list<string>, available: list<int>, in_use: list<int>, reserved: list<int>, maintenance: list<int>},
     *     categories: list<array{name: string, available: int, in_use: int, reserved: int, maintenance: int, unavailable: int}>,
     *     branches: list<array{name: string, days: list<int>}>
     * }
     */
    public function charts(Builder $baseQuery): array
    {
        $assets = $this->fleetRows($baseQuery);
        $total = $assets->count();
        $start = now()->copy()->subDays(29)->startOfDay();
        $days = collect(range(0, 29))->map(fn (int $offset) => $start->copy()->addDays($offset));
        $commitments = $this->commitmentsFor($assets->pluck('id'), $start, now()->endOfDay());

        $daily = [
            'categories' => $days->map(fn (Carbon $day) => $day->format('d/m'))->all(),
            'available' => [],
            'in_use' => [],
            'reserved' => [],
            'maintenance' => [],
        ];

        foreach ($days as $day) {
            $counts = $this->commitmentCountsOn($commitments, $day);
            $busy = $counts['in_use'] + $counts['reserved'] + $counts['maintenance'] + $counts['unavailable'];
            $daily['available'][] = max($total - $busy, 0);
            $daily['in_use'][] = $counts['in_use'];
            $daily['reserved'][] = $counts['reserved'];
            $daily['maintenance'][] = $counts['maintenance'];
        }

        $last = count($daily['categories']) - 1;

        if ($last >= 0) {
            $today = $this->statusSnapshot($assets);

            foreach (['available', 'in_use', 'reserved', 'maintenance'] as $card) {
                $daily[$card][$last] = $today[$card];
            }
        }

        return [
            'daily' => $daily,
            'categories' => $this->categoryStacks($assets),
            'branches' => $this->branchHeatmap($assets, $commitments, $days),
        ];
    }

    /**
     * Alertas e resumo ao lado da tabela, no mesmo recorte da listagem.
     *
     * @param  array<string, array{count: int}>  $summary
     * @return array{
     *     alerts: list<array{key: string, title: string, count: int, message: string}>,
     *     period: list<array{label: string, value: string}>
     * }
     */
    public function highlights(Builder $baseQuery, array $summary): array
    {
        $assets = $this->fleetRows($baseQuery);
        $lowAvailability = $this->lowAvailabilityCount($assets);
        $upcomingMaintenance = $this->upcomingMaintenanceCount($assets->pluck('id'));
        $criticalStock = $this->criticalStockCount();
        $total = (int) ($summary['total']['count'] ?? 0);
        $available = (int) ($summary['available']['count'] ?? 0);
        $reserved = (int) ($summary['reserved']['count'] ?? 0);
        $inUse = (int) ($summary['in_use']['count'] ?? 0);
        $maintenance = (int) ($summary['maintenance']['count'] ?? 0);
        $unavailable = (int) ($summary['unavailable']['count'] ?? 0);
        $rate = fn (int $part) => $total > 0 ? (int) round(($part / $total) * 100) : 0;

        return [
            'alerts' => [
                [
                    'key' => 'low_availability',
                    'title' => 'Baixa disponibilidade',
                    'count' => $lowAvailability,
                    'message' => $this->countPhrase(
                        $lowAvailability,
                        'equipamento',
                        'equipamentos',
                        'com disponibilidade abaixo de 20%.',
                    ),
                ],
                [
                    'key' => 'upcoming_maintenance',
                    'title' => 'Manutenção próxima',
                    'count' => $upcomingMaintenance,
                    'message' => $this->countPhrase(
                        $upcomingMaintenance,
                        'equipamento',
                        'equipamentos',
                        'com manutenção prevista nos próximos 30 dias.',
                    ),
                ],
                [
                    'key' => 'critical_stock',
                    'title' => 'Estoque crítico (produtos)',
                    'count' => $criticalStock,
                    'message' => $this->countPhrase(
                        $criticalStock,
                        'produto',
                        'produtos',
                        'com estoque abaixo do nível mínimo.',
                    ),
                ],
            ],
            'period' => [
                ['label' => 'Taxa de disponibilidade geral', 'value' => $rate($available).'%'],
                ['label' => 'Taxa de utilização', 'value' => $rate($inUse + $reserved).'%'],
                ['label' => 'Itens reservados', 'value' => (string) $reserved],
                ['label' => 'Itens em manutenção', 'value' => (string) $maintenance],
                ['label' => 'Itens indisponíveis', 'value' => (string) $unavailable],
            ],
        ];
    }

    /**
     * @param  Collection<int, Asset>  $assets
     * @return Collection<int, Asset>
     */
    public function presentRows(Collection $assets): Collection
    {
        if ($assets->isEmpty()) {
            return $assets;
        }

        $assets->load([
            'product.category:id,name',
            'product.attachments' => fn ($query) => $query->where('mime_type', 'like', 'image/%'),
        ]);

        $start = now()->startOfDay();
        $end = now()->copy()->addDays(29)->endOfDay();
        $commitments = $this->commitmentsFor($assets->pluck('id'), $start, $end)->groupBy('asset_id');

        return $assets->each(function ($asset) use ($commitments) {
            $rows = $commitments->get($asset->id, collect());
            $blocked = $this->blockedDays((string) $asset->status, $rows);

            $next = $rows
                ->filter(fn (OperationalCommitment $row) => $row->start_date && $row->start_date->copy()->startOfDay()->gte(now()->startOfDay()))
                ->sortBy(fn (OperationalCommitment $row) => $row->start_date->timestamp)
                ->first();

            $image = $asset->product?->attachments?->first(fn ($attachment) => $attachment->is_image);

            $asset->setAttribute('image_url', $image?->url);
            $asset->setAttribute('category_name', $asset->product?->category?->name);
            $asset->setAttribute('code', $asset->product?->sku ?: $asset->asset_tag);
            $asset->setAttribute('availability_percent', (int) round((1 - ($blocked / 30)) * 100));
            $asset->setAttribute('next_reservation', $next ? [
                'date' => $next->start_date->toDateString(),
                'in_days' => (int) now()->startOfDay()->diffInDays($next->start_date->copy()->startOfDay(), false),
            ] : null);
        });
    }

    /**
     * @param  Collection<int, object>  $assets
     */
    private function lowAvailabilityCount(Collection $assets): int
    {
        if ($assets->isEmpty()) {
            return 0;
        }

        $start = now()->startOfDay();
        $end = now()->copy()->addDays(29)->endOfDay();
        $commitments = $this->commitmentsFor($assets->pluck('id'), $start, $end)->groupBy('asset_id');

        return $assets->filter(function ($asset) use ($commitments) {
            $rows = $commitments->get($asset->id, collect());

            return $this->availabilityPercent((string) $asset->status, $rows) < 20;
        })->count();
    }

    /**
     * @param  Collection<int, mixed>  $assetIds
     */
    private function upcomingMaintenanceCount(Collection $assetIds): int
    {
        if ($assetIds->isEmpty()) {
            return 0;
        }

        $start = now()->toDateString();
        $end = now()->copy()->addDays(30)->toDateString();

        return OperationalCommitment::query()
            ->where('status', 'active')
            ->where('availability_type', AvailabilityType::Maintenance->value)
            ->whereIn('asset_id', $assetIds->all())
            ->whereDate('start_date', '<=', $end)
            ->where(function (Builder $query) use ($start) {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', $start);
            })
            ->distinct()
            ->count('asset_id');
    }

    private function criticalStockCount(): int
    {
        $products = Product::query()
            ->where('is_service', false)
            ->whereNotNull('stock_min')
            ->get(['id', 'stock_min', 'control_mode', 'is_service', 'rental_enabled', 'sale_enabled', 'tracks_stock']);

        if ($products->isEmpty()) {
            return 0;
        }

        $ids = $products->pluck('id');
        $availableAssets = Asset::query()
            ->whereIn('product_id', $ids)
            ->where('status', AssetStatus::Available->value)
            ->selectRaw('product_id, COUNT(*) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');
        $balances = StockBalance::query()
            ->whereIn('product_id', $ids)
            ->selectRaw('product_id, SUM(quantity - reserved_quantity) as available')
            ->groupBy('product_id')
            ->pluck('available', 'product_id');

        return $products->filter(function (Product $product) use ($availableAssets, $balances) {
            $minimum = (float) $product->stock_min;

            if (ProductStockRules::hasRentalFleet($product)) {
                return (int) ($availableAssets[$product->id] ?? 0) < $minimum;
            }

            if (ProductStockRules::hasSaleQuantityStock($product)) {
                return (float) ($balances[$product->id] ?? 0) < $minimum;
            }

            return false;
        })->count();
    }

    /**
     * @param  Collection<int, OperationalCommitment>  $rows
     */
    private function blockedDays(string $status, Collection $rows): int
    {
        $blocked = 0;
        $coveredAny = false;

        for ($offset = 0; $offset < 30; $offset++) {
            $day = now()->copy()->startOfDay()->addDays($offset);

            if ($this->covers($rows, $day)) {
                $blocked++;
                $coveredAny = true;
            }
        }

        $statusCard = $this->cardForStatus($status);

        if (! $coveredAny && $statusCard !== null && $statusCard !== 'available') {
            return 30;
        }

        return $blocked;
    }

    /**
     * @param  Collection<int, OperationalCommitment>  $rows
     */
    private function availabilityPercent(string $status, Collection $rows): int
    {
        return (int) round((1 - ($this->blockedDays($status, $rows) / 30)) * 100);
    }

    private function countPhrase(int $count, string $singular, string $plural, string $rest): string
    {
        $noun = $count === 1 ? $singular : $plural;

        return "{$count} {$noun} {$rest}";
    }

    /**
     * @return list<string>|null
     */
    private function statusesForCard(string $card): ?array
    {
        return match ($card) {
            'available' => [AssetStatus::Available->value],
            'reserved' => [AssetStatus::Reserved->value],
            'in_use' => [AssetStatus::Allocated->value, AssetStatus::WithClient->value],
            'maintenance' => [AssetStatus::Maintenance->value],
            'unavailable' => [AssetStatus::Sold->value],
            default => null,
        };
    }

    /**
     * @param  list<string>|null  $statuses
     */
    private function fleetDelta(Builder $baseQuery, ?array $statuses): ?float
    {
        $monthStart = now()->startOfMonth();

        $scoped = function () use ($baseQuery, $statuses): Builder {
            $query = (clone $baseQuery)->setEagerLoads([])->reorder();
            $query->getQuery()->columns = null;

            if ($statuses !== null) {
                $query->whereIn('assets.status', $statuses);
            }

            return $query;
        };

        $current = $scoped()->count();
        $previous = $scoped()
            ->withTrashed()
            ->where('assets.created_at', '<', $monthStart)
            ->where(function (Builder $query) use ($monthStart): void {
                $query->whereNull('assets.deleted_at')
                    ->orWhere('assets.deleted_at', '>=', $monthStart);
            })
            ->count();

        if ($previous === 0 && $current === 0) {
            return null;
        }

        if ($previous === 0) {
            return $current > 0 ? 100.0 : null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * @return Collection<int, object>
     */
    private function fleetRows(Builder $baseQuery): Collection
    {
        $query = (clone $baseQuery)->setEagerLoads([])->reorder();
        $query->getQuery()->columns = null;

        return $query->get(['assets.id', 'assets.product_id', 'assets.status', 'assets.branch_id']);
    }

    /**
     * @param  Collection<int, mixed>  $assetIds
     * @return Collection<int, OperationalCommitment>
     */
    private function commitmentsFor(Collection $assetIds, Carbon $start, Carbon $end): Collection
    {
        if ($assetIds->isEmpty()) {
            return collect();
        }

        return OperationalCommitment::query()
            ->where('status', 'active')
            ->whereIn('asset_id', $assetIds->all())
            ->whereDate('start_date', '<=', $end->toDateString())
            ->where(function (Builder $query) use ($start) {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', $start->toDateString());
            })
            ->get(['asset_id', 'availability_type', 'start_date', 'end_date']);
    }

    /**
     * @param  Collection<int, OperationalCommitment>  $commitments
     * @return array{in_use: int, reserved: int, maintenance: int, unavailable: int, busy: int}
     */
    private function commitmentCountsOn(Collection $commitments, Carbon $day): array
    {
        $counts = ['in_use' => 0, 'reserved' => 0, 'maintenance' => 0, 'unavailable' => 0, 'busy' => 0];
        $seen = [];

        foreach ($commitments as $commitment) {
            if (! $this->covers(collect([$commitment]), $day)) {
                continue;
            }

            $assetId = (string) $commitment->asset_id;

            if (isset($seen[$assetId])) {
                continue;
            }

            $seen[$assetId] = true;
            $bucket = match ($commitment->availability_type) {
                AvailabilityType::Rented => 'in_use',
                AvailabilityType::Reserved => 'reserved',
                AvailabilityType::Maintenance => 'maintenance',
                AvailabilityType::Unavailable => 'unavailable',
                default => null,
            };

            if ($bucket === null) {
                continue;
            }

            $counts[$bucket]++;
            $counts['busy']++;
        }

        return $counts;
    }

    /**
     * @param  Collection<int, OperationalCommitment>  $rows
     */
    private function covers(Collection $rows, Carbon $day): bool
    {
        return $rows->contains(function (OperationalCommitment $row) use ($day) {
            $start = $row->start_date?->copy()->startOfDay();
            $end = $row->end_date?->copy()->endOfDay();

            if (! $start) {
                return false;
            }

            return $day->greaterThanOrEqualTo($start) && ($end === null || $day->lessThanOrEqualTo($end));
        });
    }

    /**
     * @param  Collection<int, object>  $assets
     * @return list<array{name: string, available: int, in_use: int, reserved: int, maintenance: int, unavailable: int}>
     */
    private function categoryStacks(Collection $assets): array
    {
        $products = Product::query()
            ->with('category:id,name')
            ->whereIn('id', $assets->pluck('product_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');

        $stacks = [];

        foreach ($assets as $asset) {
            $name = $products->get($asset->product_id)?->category?->name ?: 'Sem categoria';
            $card = $this->cardForStatus((string) $asset->status) ?? 'unavailable';
            $stacks[$name] ??= ['name' => $name, 'available' => 0, 'in_use' => 0, 'reserved' => 0, 'maintenance' => 0, 'unavailable' => 0];

            if ($card === 'total') {
                continue;
            }

            $stacks[$name][$card] = ($stacks[$name][$card] ?? 0) + 1;
        }

        return collect($stacks)
            ->sortByDesc(fn (array $stack) => array_sum(array_slice($stack, 1)))
            ->take(6)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, object>  $assets
     * @param  Collection<int, OperationalCommitment>  $commitments
     * @param  Collection<int, Carbon>  $days
     * @return list<array{name: string, days: list<int>}>
     */
    private function branchHeatmap(Collection $assets, Collection $commitments, Collection $days): array
    {
        $byBranch = $assets->groupBy(fn ($asset) => (string) ($asset->branch_id ?? ''));
        $names = Branch::query()
            ->whereIn('id', $byBranch->keys()->filter()->all())
            ->pluck('name', 'id');
        $byAsset = $commitments->groupBy('asset_id');

        return $byBranch
            ->map(function (Collection $rows, string $branchId) use ($names, $days, $byAsset) {
                $total = max($rows->count(), 1);

                return [
                    'name' => $names->get($branchId) ?: 'Sem filial',
                    'days' => $days->map(function (Carbon $day) use ($rows, $byAsset, $total) {
                        $busy = 0;
                        $isToday = $day->isSameDay(now());

                        foreach ($rows as $asset) {
                            if ($isToday) {
                                $card = $this->cardForStatus((string) $asset->status);

                                if ($card !== null && $card !== 'available') {
                                    $busy++;
                                }

                                continue;
                            }

                            $assetCommitments = $byAsset->get($asset->id, collect());

                            if ($this->covers($assetCommitments, $day)) {
                                $busy++;
                            }
                        }

                        return (int) round(($busy / $total) * 100);
                    })->all(),
                ];
            })
            ->sortByDesc(fn (array $branch) => array_sum($branch['days']))
            ->take(6)
            ->values()
            ->all();
    }

    /**
     * @param  callable(Builder): void  $apply
     * @return array{count: int}
     */
    private function bucket(Builder $baseQuery, callable $apply): array
    {
        $query = clone $baseQuery;
        $apply($query);

        return [
            'count' => (clone $query)->count(),
        ];
    }

    /**
     * @param  Collection<int, object>  $assets
     * @return array{available: int, in_use: int, reserved: int, maintenance: int, unavailable: int}
     */
    private function statusSnapshot(Collection $assets): array
    {
        $counts = ['available' => 0, 'in_use' => 0, 'reserved' => 0, 'maintenance' => 0, 'unavailable' => 0];

        foreach ($assets as $asset) {
            $card = $this->cardForStatus((string) $asset->status) ?? 'available';
            $counts[$card]++;
        }

        return $counts;
    }

    private function cardForStatus(string $status): ?string
    {
        return match ($status) {
            AssetStatus::Available->value => 'available',
            AssetStatus::Reserved->value => 'reserved',
            AssetStatus::Allocated->value, AssetStatus::WithClient->value => 'in_use',
            AssetStatus::Maintenance->value => 'maintenance',
            AssetStatus::Sold->value => 'unavailable',
            default => null,
        };
    }

    /**
     * @param  list<int>  $series
     */
    private function periodDelta(array $series): ?float
    {
        $previous = array_sum(array_slice($series, 0, 4));
        $current = array_sum(array_slice($series, 4, 4));

        if ($previous === 0 && $current === 0) {
            return null;
        }

        if ($previous === 0) {
            return $current > 0 ? 100.0 : null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
