<?php

namespace App\Support\Export;

use App\Models\Product;
use App\Services\CustomField\CustomFieldService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Tql\ProductTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class ProductCatalogExportHandler implements CatalogListExportHandler
{
    public function __construct(
        private readonly SimpleFieldQlService $tql,
    ) {}

    public function key(): string
    {
        return 'products';
    }

    public function title(): string
    {
        return 'Produtos';
    }

    public function filenamePrefix(): string
    {
        return 'produtos';
    }

    public function permission(): ?string
    {
        return 'products.view';
    }

    public function availableColumns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nome'],
            ['key' => 'sku', 'label' => 'SKU'],
            ['key' => 'status', 'label' => 'Situação'],
            ['key' => 'rental_enabled', 'label' => 'Locação'],
            ['key' => 'created_at', 'label' => 'Cadastrado em'],
        ];
    }

    public function buildQuery(Request $request, bool $applyListFilters): Builder
    {
        $query = Product::query()
            ->catalogProducts()
            ->orderBy('name');

        if (! $applyListFilters) {
            return $query;
        }

        $fields = app(CustomFieldService::class)->injectTqlFields('product', ProductTqlFields::definitions());
        AppliesEntityListFilters::apply($query, $request, $fields, $this->tql, ['name', 'sku']);

        return $query;
    }

    public function mapRow(object $record, array $selectedColumnKeys): array
    {
        /** @var Product $record */
        $row = [];

        foreach ($selectedColumnKeys as $key) {
            $value = $record->getAttribute($key);

            if (is_bool($value)) {
                $row[$key] = $value ? 'Sim' : 'Não';
            } elseif ($key === 'created_at') {
                $row[$key] = $record->created_at?->format('d/m/Y H:i') ?? '';
            } else {
                $row[$key] = (string) ($value ?? '');
            }
        }

        return $row;
    }
}
