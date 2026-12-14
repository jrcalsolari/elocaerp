<?php

namespace App\Services\Commercial;

use App\Enums\PriceTablePurpose;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\PriceTableItemPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PriceTableService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): PriceTable
    {
        return DB::transaction(function () use ($data) {
            $items = $data['items'] ?? [];
            unset($data['items']);

            $priceTable = PriceTable::query()->create($this->normalizeTableAttributes($data));
            $this->syncItems($priceTable, $items);

            return $priceTable->fresh(['items.product', 'items.periods']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PriceTable $priceTable, array $data): PriceTable
    {
        return DB::transaction(function () use ($priceTable, $data) {
            $items = $data['items'] ?? [];
            unset($data['items']);

            $priceTable->update($this->normalizeTableAttributes($data));
            $this->syncItems($priceTable, $items);

            return $priceTable->fresh(['items.product', 'items.periods']);
        });
    }

    /**
     * Tabela padrão vigente na data do documento (hoje, quando não informada). Se a marcada como padrão estiver
     * vencida ou ainda não começou, não há tabela: o preço vem do cadastro do produto e a tela avisa
     * (QA2-COM-013). Nunca escolhe outra tabela por ordem alfabética.
     */
    public static function defaultForPurpose(PriceTablePurpose $purpose, ?string $referenceDate = null): ?PriceTable
    {
        return PriceTable::query()
            ->active()
            ->forPurpose($purpose)
            ->validOn($referenceDate)
            ->where('is_default', true)
            ->first();
    }

    /**
     * Tabelas oferecidas no seletor do documento: só as ativas e vigentes na data de referência.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function catalogForPurpose(PriceTablePurpose $purpose, ?string $referenceDate = null): array
    {
        return self::catalogPayload(
            PriceTable::query()->active()->forPurpose($purpose)->validOn($referenceDate),
        );
    }

    /**
     * Catálogo do formulário de documento: todas as tabelas ativas, com a vigência. O formulário filtra pela data
     * do documento que está na tela, a mesma que o backend valida (QA2-COM-020), mostra a tabela já gravada
     * mesmo vencida, marcada (QA2-COM-012), e sabe o nome da padrão fora da vigência para avisar (QA2-COM-013).
     *
     * A tabela gravada no documento em edição entra mesmo inativa ou excluída, marcada como `unavailable`
     * (QA2-COM-012): o chip mostra de onde veio o preço gravado, e o formulário não precifica itens novos por ela.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function documentCatalogForPurpose(PriceTablePurpose $purpose, ?string $documentPriceTableId = null): array
    {
        $query = filled($documentPriceTableId)
            ? PriceTable::query()
                ->withTrashed()
                ->forPurpose($purpose)
                ->where(fn ($inner) => $inner
                    ->where(fn ($active) => $active->active()->whereNull('deleted_at'))
                    ->orWhere('id', $documentPriceTableId))
            : PriceTable::query()->active()->forPurpose($purpose);

        return self::catalogPayload($query);
    }

    /**
     * @param  Builder<PriceTable>  $query
     * @return array<int, array<string, mixed>>
     */
    private static function catalogPayload($query): array
    {
        return $query
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'purpose', 'is_default', 'period_brackets', 'valid_from', 'valid_until', 'active', 'deleted_at'])
            ->map(fn (PriceTable $table) => [
                'id' => $table->id,
                'name' => $table->name,
                'purpose' => $table->purpose->value,
                'is_default' => $table->is_default,
                'period_brackets' => $table->period_brackets ?? [],
                'valid_from' => $table->valid_from?->toDateString(),
                'valid_until' => $table->valid_until?->toDateString(),
                'unavailable' => ! $table->active || $table->trashed(),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function itemsPayload(?PriceTablePurpose $purpose = null): array
    {
        $query = PriceTableItem::query()
            ->with(['periods:id,price_table_item_id,up_to_days,unit_price'])
            ->select(['id', 'price_table_id', 'product_id', 'unit_price', 'min_quantity']);

        if ($purpose) {
            $query->whereHas('priceTable', fn ($q) => $q->forPurpose($purpose));
        }

        return $query->get()->map(function (PriceTableItem $item) {
            return [
                'price_table_id' => $item->price_table_id,
                'product_id' => $item->product_id,
                'unit_price' => $item->unit_price,
                'min_quantity' => $item->min_quantity,
                'periods' => $item->periods->map(fn (PriceTableItemPeriod $period) => [
                    'up_to_days' => $period->up_to_days,
                    'unit_price' => $period->unit_price,
                ])->values()->all(),
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeTableAttributes(array $data): array
    {
        $purpose = $data['purpose'] ?? PriceTablePurpose::Sale->value;

        if ($purpose !== PriceTablePurpose::Rental->value) {
            $data['period_brackets'] = null;
        } elseif (isset($data['period_brackets']) && is_array($data['period_brackets'])) {
            $data['period_brackets'] = collect($data['period_brackets'])
                ->map(fn ($days) => (int) $days)
                ->filter(fn (int $days) => $days > 0)
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        return $data;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(PriceTable $priceTable, array $items): void
    {
        $keptIds = [];
        $brackets = collect($priceTable->period_brackets ?? [])
            ->map(fn ($days) => (int) $days)
            ->filter(fn (int $days) => $days > 0)
            ->unique()
            ->sort()
            ->values();

        foreach ($items as $row) {
            if (empty($row['product_id'])) {
                continue;
            }

            $payload = [
                'product_id' => $row['product_id'],
                'product_variant_id' => $row['product_variant_id'] ?? null,
                'unit_price' => $row['unit_price'] ?? 0,
                'min_quantity' => $row['min_quantity'] ?? 1,
            ];

            if (! empty($row['id'])) {
                $item = PriceTableItem::query()
                    ->where('price_table_id', $priceTable->id)
                    ->findOrFail($row['id']);
                $item->update($payload);
            } else {
                $item = $priceTable->items()->updateOrCreate(
                    [
                        'product_id' => $row['product_id'],
                        'product_variant_id' => $payload['product_variant_id'],
                    ],
                    $payload,
                );
            }

            $keptIds[] = $item->id;

            if ($priceTable->purpose === PriceTablePurpose::Rental) {
                $this->syncItemPeriods($item, $row['periods'] ?? [], $brackets);
            } else {
                $item->periods()->delete();
            }
        }

        $priceTable->items()->whereNotIn('id', $keptIds)->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $periods
     * @param  Collection<int, int>  $brackets
     */
    private function syncItemPeriods(PriceTableItem $item, array $periods, $brackets): void
    {
        $keptPeriodIds = [];
        $periodMap = collect($periods)->keyBy(fn ($period) => (int) ($period['up_to_days'] ?? 0));

        foreach ($brackets as $days) {
            $days = (int) $days;
            $entry = $periodMap->get($days);
            $price = $entry['unit_price'] ?? null;

            if ($price === null || $price === '') {
                continue;
            }

            $period = $item->periods()->updateOrCreate(
                ['up_to_days' => $days],
                ['unit_price' => $price],
            );
            $keptPeriodIds[] = $period->id;
        }

        $item->periods()->whereNotIn('id', $keptPeriodIds)->delete();

        $lastBracket = $brackets->last();
        $lastPeriod = $lastBracket
            ? $item->periods()->where('up_to_days', $lastBracket)->first()
            : null;

        if ($lastPeriod) {
            $item->update(['unit_price' => $lastPeriod->unit_price]);
            $item->refresh();
        }
    }
}
