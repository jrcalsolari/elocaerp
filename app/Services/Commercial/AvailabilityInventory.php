<?php

namespace App\Services\Commercial;

use App\Enums\AssetStatus;
use App\Enums\AvailabilityType;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Models\Asset;
use App\Models\CommercialDocumentItem;
use App\Models\OperationalCommitment;
use App\Models\Product;
use App\Models\StockBalance;
use App\Support\ProductStockRules;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class AvailabilityInventory
{
    /**
     * @return array{tracks_stock: bool, kind: string, stock: float|null}
     */
    public function stockSnapshot(Product $product, ?string $warehouseId = null): array
    {
        if (! ProductStockRules::tracksPhysicalStock($product)) {
            return [
                'tracks_stock' => false,
                'kind' => 'untracked',
                'stock' => null,
            ];
        }

        if (ProductStockRules::isHybrid($product)) {
            $saleStock = 0.0;
            $rentalStock = 0.0;

            if (ProductStockRules::hasSaleQuantityStock($product)) {
                $balanceQuery = StockBalance::query()->where('product_id', $product->id);
                if ($warehouseId) {
                    $balanceQuery->where('warehouse_id', $warehouseId);
                }
                $saleStock = (float) $balanceQuery->sum('quantity');
            }

            if (ProductStockRules::hasRentalFleet($product)) {
                $assetQuery = Asset::query()
                    ->rentableForRental()
                    ->where('product_id', $product->id)
                    ->whereNotIn('status', [AssetStatus::Sold->value, AssetStatus::Maintenance->value]);

                if ($warehouseId) {
                    $assetQuery->where('warehouse_id', $warehouseId);
                }

                $rentalStock = (float) $assetQuery->count();
            }

            return [
                'tracks_stock' => true,
                'kind' => 'hybrid',
                'stock' => $rentalStock,
                'sale_stock' => $saleStock,
                'rental_stock' => $rentalStock,
            ];
        }

        if (ProductStockRules::hasRentalFleet($product)) {
            $query = Asset::query()
                ->rentableForRental()
                ->where('product_id', $product->id)
                ->whereNotIn('status', [AssetStatus::Sold->value, AssetStatus::Maintenance->value]);

            if ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            }

            return [
                'tracks_stock' => true,
                'kind' => 'serialized',
                'stock' => (float) $query->count(),
            ];
        }

        $query = StockBalance::query()->where('product_id', $product->id);

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        return [
            'tracks_stock' => true,
            'kind' => 'quantity',
            'stock' => (float) $query->sum('quantity'),
        ];
    }

    /**
     * @param  array<int, string>  $productIds
     * @return Collection<int, OperationalCommitment>
     */
    public function commitmentsForProducts(array $productIds, string $startDate, string $endDate): Collection
    {
        if ($productIds === []) {
            return collect();
        }

        $today = now()->toDateString();

        $commitments = OperationalCommitment::query()
            ->whereIn('reservation_product_id', $productIds)
            ->where('status', 'active')
            ->where('start_date', '<=', $endDate)
            ->where(function ($query) use ($startDate, $today) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $startDate)
                    ->orWhere('end_date', '<', $today);
            })
            ->orderBy('start_date')
            ->get();

        return $this->mergeRentalItemCommitments($commitments, $productIds, $startDate, $endDate, $today);
    }

    public function occupiesDate(OperationalCommitment $commitment, string $date): bool
    {
        $start = $this->dateString($commitment->start_date);
        $end = $this->dateString($commitment->end_date) ?? $start;

        if ($start === null) {
            return false;
        }

        if ($this->isOverdue($commitment) && $date >= $start) {
            return true;
        }

        return $start <= $date && $end >= $date;
    }

    public function layer(OperationalCommitment $commitment, string $date): string
    {
        $end = $this->dateString($commitment->end_date) ?? $this->dateString($commitment->start_date);

        if ($this->isOverdue($commitment) && $end !== null && $date > $end) {
            return 'at_risk';
        }

        if ($commitment->availability_type === AvailabilityType::Maintenance) {
            return 'confirmed';
        }

        if ($this->isConfirmedCommitment($commitment)) {
            return 'confirmed';
        }

        return 'projected';
    }

    public function isOverdue(OperationalCommitment $commitment): bool
    {
        if ($commitment->status !== 'active') {
            return false;
        }

        $end = $this->dateString($commitment->end_date);

        return $end !== null && $end < now()->toDateString();
    }

    /**
     * @param  Collection<int, OperationalCommitment>  $dayCommitments
     * @return array{
     *     stock: float|null,
     *     confirmed: float,
     *     projected: float,
     *     at_risk: float,
     *     available: float|null,
     *     tracks_stock: bool,
     *     kind: string,
     *     tone: string
     * }
     */
    public function dayCell(array $snapshot, Collection $dayCommitments, string $date): array
    {
        $confirmed = 0.0;
        $projected = 0.0;
        $atRisk = 0.0;

        foreach ($dayCommitments as $commitment) {
            $quantity = (float) $commitment->quantity;
            $layer = $this->layer($commitment, $date);

            match ($layer) {
                'at_risk' => $atRisk += $quantity,
                'projected' => $projected += $quantity,
                default => $confirmed += $quantity,
            };
        }

        $tracks = $snapshot['tracks_stock'] === true;
        $stock = $tracks ? (float) $snapshot['stock'] : null;
        $occupied = $confirmed + $projected + $atRisk;
        $available = $tracks ? $stock - $occupied : null;

        return [
            'stock' => $tracks ? $this->qty($stock) : null,
            'confirmed' => $this->qty($confirmed),
            'projected' => $this->qty($projected),
            'at_risk' => $this->qty($atRisk),
            'available' => $tracks ? $this->qty($available) : null,
            'tracks_stock' => $tracks,
            'kind' => $snapshot['kind'],
            'tone' => $this->tone($tracks, $available, $confirmed, $projected, $atRisk),
        ];
    }

    /**
     * @return list<string>
     */
    public function dateRange(string $startDate, string $endDate, int $maxDays = 31): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        if ($start->diffInDays($end) >= $maxDays) {
            $end = $start->copy()->addDays($maxDays - 1);
        }

        $dates = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    public function qty(?float $value): int|float
    {
        if ($value === null) {
            return 0;
        }

        $rounded = round($value, 2);

        return abs($rounded - (int) $rounded) < 0.001 ? (int) $rounded : $rounded;
    }

    private function tone(bool $tracks, ?float $available, float $confirmed, float $projected, float $atRisk): string
    {
        if (! $tracks) {
            return 'untracked';
        }

        if ($atRisk > 0) {
            return 'at_risk';
        }

        if ($available !== null && $available <= 0) {
            return 'unavailable';
        }

        if ($projected > 0) {
            return 'projected';
        }

        if ($confirmed > 0) {
            return 'partial';
        }

        return 'available';
    }

    /**
     * Item quantitativo de locação ativa ocupa a célula mesmo sem `operational_commitments`
     * (ex.: wizard sem start_date no payload, ou compromisso só gerado para seriado).
     *
     * @param  Collection<int, OperationalCommitment>  $commitments
     * @param  array<int, string>  $productIds
     * @return Collection<int, OperationalCommitment>
     */
    private function mergeRentalItemCommitments(
        Collection $commitments,
        array $productIds,
        string $startDate,
        string $endDate,
        string $today,
    ): Collection {
        $covered = [];

        foreach ($commitments as $commitment) {
            if ($commitment->commercial_document_id && $commitment->product_id) {
                $covered[$commitment->commercial_document_id.'|'.$commitment->product_id] = true;
            }
        }

        $items = CommercialDocumentItem::query()
            ->whereIn('product_id', $productIds)
            ->whereNotNull('product_id')
            ->whereHas('document', function ($query) use ($startDate, $endDate, $today) {
                $query->where('type', CommercialDocumentType::Rental)
                    ->whereNotIn('status', ['draft', 'cancelled', 'completed', 'reversed'])
                    ->where(function ($dates) use ($endDate) {
                        $dates->whereNull('start_date')
                            ->orWhere('start_date', '<=', $endDate);
                    })
                    ->where(function ($dates) use ($startDate, $today) {
                        $dates->whereNull('end_date')
                            ->orWhere('end_date', '>=', $startDate)
                            ->orWhere('end_date', '<', $today);
                    });
            })
            ->with(['document:id,type,status,start_date,end_date,issue_date'])
            ->get();

        foreach ($items as $item) {
            $key = $item->commercial_document_id.'|'.$item->product_id;

            if (isset($covered[$key])) {
                continue;
            }

            $synthetic = $this->commitmentFromRentalItem($item);

            if ($synthetic === null) {
                continue;
            }

            $covered[$key] = true;
            $commitments->push($synthetic);
        }

        return $commitments;
    }

    private function commitmentFromRentalItem(CommercialDocumentItem $item): ?OperationalCommitment
    {
        $document = $item->document;

        if ($document === null) {
            return null;
        }

        $start = $this->dateString($document->start_date) ?? $this->dateString($document->issue_date);

        if ($start === null) {
            return null;
        }

        $status = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;
        $confirmed = ! in_array($status, ['pending'], true);

        return new OperationalCommitment([
            'commercial_document_id' => $item->commercial_document_id,
            'product_id' => $item->product_id,
            'asset_id' => null,
            'commitment_type' => $confirmed ? CommitmentType::Rental : CommitmentType::Reservation,
            'availability_type' => $confirmed ? AvailabilityType::Rented : AvailabilityType::Reserved,
            'start_date' => $start,
            'end_date' => $this->dateString($document->end_date),
            'quantity' => (float) $item->quantity,
            'status' => 'active',
        ]);
    }

    private function isConfirmedCommitment(OperationalCommitment $commitment): bool
    {
        if (filled($commitment->asset_id)) {
            return true;
        }

        $type = $commitment->commitment_type instanceof CommitmentType
            ? $commitment->commitment_type
            : CommitmentType::tryFrom((string) ($commitment->commitment_type ?? ''));

        if (in_array($type, [CommitmentType::Allocation, CommitmentType::Rental], true)) {
            return true;
        }

        $availability = $commitment->availability_type instanceof AvailabilityType
            ? $commitment->availability_type
            : AvailabilityType::tryFrom((string) ($commitment->availability_type ?? ''));

        return in_array($availability, [AvailabilityType::Rented, AvailabilityType::Unavailable], true);
    }

    private function dateString(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        if (is_string($value) && $value !== '') {
            return Carbon::parse($value)->toDateString();
        }

        return null;
    }
}
