<?php

namespace App\Support\Export;

use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class ConfigurableCatalogExportHandler implements CatalogListExportHandler
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<int, array{key: string, label: string}>  $columns
     * @param  array<string, mixed>|callable(): array<string, mixed>  $tqlFields
     * @param  list<string>  $searchColumns
     * @param  Closure(Builder, Request, bool): void|null  $queryConfigurator
     * @param  Closure(Builder, Request): void|null  $postFilterConfigurator
     * @param  Closure(object, string): string|null  $cellMapper
     */
    public function __construct(
        private readonly string $key,
        private readonly string $title,
        private readonly string $filenamePrefix,
        private readonly ?string $permission,
        private readonly string $modelClass,
        private readonly array $columns,
        /** @var array<string, mixed>|callable(): array<string, mixed> */
        private readonly mixed $tqlFields,
        private readonly SimpleFieldQlService $tql,
        private readonly array $searchColumns = [],
        private readonly ?Closure $queryConfigurator = null,
        private readonly ?Closure $postFilterConfigurator = null,
        private readonly ?Closure $cellMapper = null,
        private readonly string $defaultOrderColumn = 'name',
        private readonly string $defaultOrderDirection = 'asc',
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function filenamePrefix(): string
    {
        return $this->filenamePrefix;
    }

    public function permission(): ?string
    {
        return $this->permission;
    }

    public function availableColumns(): array
    {
        return $this->columns;
    }

    public function buildQuery(Request $request, bool $applyListFilters): Builder
    {
        $query = $this->modelClass::query()->orderBy($this->defaultOrderColumn, $this->defaultOrderDirection);

        if ($this->queryConfigurator !== null) {
            ($this->queryConfigurator)($query, $request, $applyListFilters);
        }

        if (! $applyListFilters) {
            return $query;
        }

        $fields = is_callable($this->tqlFields) ? ($this->tqlFields)() : $this->tqlFields;
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $this->tql, $this->searchColumns);

        if ($this->postFilterConfigurator !== null) {
            ($this->postFilterConfigurator)($query, $request, $filterValues);
        }

        return $query;
    }

    public function mapRow(object $record, array $selectedColumnKeys): array
    {
        /** @var Model $record */
        $row = [];

        foreach ($selectedColumnKeys as $key) {
            if ($this->cellMapper !== null) {
                $mapped = ($this->cellMapper)($record, $key);

                if ($mapped !== '') {
                    $row[$key] = $mapped;

                    continue;
                }
            }

            $value = $record->getAttribute($key);
            $row[$key] = $this->formatValue($record, $key, $value);
        }

        return $row;
    }

    private function formatValue(Model $record, string $key, mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            if (method_exists($value, 'label')) {
                return (string) $value->label();
            }

            return (string) $value->value;
        }

        if (is_bool($value)) {
            return $value ? 'Sim' : 'Não';
        }

        if ($key === 'created_at' && $value !== null) {
            return $record->created_at?->format('d/m/Y H:i') ?? '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('d/m/Y');
        }

        if (is_numeric($value) && in_array($key, ['balance', 'iss_rate', 'rate_percent'], true)) {
            return number_format((float) $value, 2, ',', '.');
        }

        return (string) ($value ?? '');
    }
}
