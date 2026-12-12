<?php

namespace App\Support\Export;

use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class LookupCatalogExportHandler implements CatalogListExportHandler
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<int, array{key: string, label: string, type?: string}>  $fields
     * @param  list<string>  $searchColumns
     */
    public function __construct(
        private readonly string $key,
        private readonly string $title,
        private readonly string $filenamePrefix,
        private readonly ?string $permission,
        private readonly string $modelClass,
        private readonly array $fields,
        private readonly array $searchColumns,
        private readonly SimpleFieldQlService $tql,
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
        $columns = [];

        foreach ($this->fields as $field) {
            $columns[] = [
                'key' => $field['key'],
                'label' => $field['label'],
            ];
        }

        if (! collect($this->fields)->contains(fn (array $field) => $field['key'] === 'active')) {
            $columns[] = ['key' => 'active', 'label' => 'Ativo'];
        }

        $columns[] = ['key' => 'created_at', 'label' => 'Cadastrado em'];

        return $columns;
    }

    public function buildQuery(Request $request, bool $applyListFilters): Builder
    {
        $query = $this->modelClass::query()->orderBy('name');

        if (! $applyListFilters) {
            return $query;
        }

        $tqlFields = AppliesEntityListFilters::lookupFieldDefinitions($this->fields);
        AppliesEntityListFilters::apply($query, $request, $tqlFields, $this->tql, $this->searchColumns);

        return $query;
    }

    public function mapRow(object $record, array $selectedColumnKeys): array
    {
        /** @var Model $record */
        $row = [];

        foreach ($selectedColumnKeys as $key) {
            $value = $record->getAttribute($key);

            if ($value instanceof \BackedEnum) {
                $row[$key] = (string) $value->value;
            } elseif (is_bool($value)) {
                $row[$key] = $value ? 'Sim' : 'Não';
            } elseif ($key === 'created_at' && $value !== null) {
                $row[$key] = $record->created_at?->format('d/m/Y H:i') ?? '';
            } else {
                $row[$key] = (string) ($value ?? '');
            }
        }

        return $row;
    }
}
