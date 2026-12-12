<?php

namespace App\Support\Export;

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Tql\StatusDefinitionTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class StatusCatalogExportHandler implements CatalogListExportHandler
{
    public function __construct(
        private readonly SimpleFieldQlService $tql,
    ) {}

    public function key(): string
    {
        return 'statuses';
    }

    public function title(): string
    {
        return 'Situações';
    }

    public function filenamePrefix(): string
    {
        return 'situacoes';
    }

    public function permission(): ?string
    {
        return 'partners.view';
    }

    public function availableColumns(): array
    {
        return [
            ['key' => 'entity_type', 'label' => 'Módulo'],
            ['key' => 'key', 'label' => 'Chave'],
            ['key' => 'label', 'label' => 'Rótulo'],
            ['key' => 'color', 'label' => 'Cor'],
            ['key' => 'is_default', 'label' => 'Padrão'],
            ['key' => 'is_active', 'label' => 'Ativo'],
            ['key' => 'affects_stock', 'label' => 'Afeta estoque'],
            ['key' => 'affects_financial', 'label' => 'Afeta financeiro'],
            ['key' => 'blocks_editing', 'label' => 'Bloqueia edição'],
            ['key' => 'show_in_listing', 'label' => 'Exibir na listagem'],
            ['key' => 'sort_order', 'label' => 'Ordem'],
            ['key' => 'created_at', 'label' => 'Cadastrado em'],
        ];
    }

    public function buildQuery(Request $request, bool $applyListFilters): Builder
    {
        $query = StatusDefinition::query()->orderBy('entity_type')->orderBy('sort_order');

        if (! $applyListFilters) {
            return $query;
        }

        $this->applyStatusSearch($query, $request);

        $fields = StatusDefinitionTqlFields::definitions();
        AppliesEntityListFilters::apply($query, $request, $fields, $this->tql, []);

        $entityType = EntityType::tryFrom((string) $request->input('entity_type', ''));
        if ($entityType) {
            $query->where('entity_type', $entityType);
        }

        return $query;
    }

    public function mapRow(object $record, array $selectedColumnKeys): array
    {
        /** @var StatusDefinition $record */
        $row = [];

        foreach ($selectedColumnKeys as $key) {
            $value = $record->getAttribute($key);

            if ($key === 'entity_type' && $value instanceof EntityType) {
                $row[$key] = $value->label();
            } elseif (is_bool($value)) {
                $row[$key] = $value ? 'Sim' : 'Não';
            } elseif ($key === 'created_at') {
                $row[$key] = $record->created_at?->format('d/m/Y H:i') ?? '';
            } else {
                $row[$key] = (string) ($value ?? '');
            }
        }

        return $row;
    }

    private function applyStatusSearch(Builder $query, Request $request): void
    {
        $search = trim((string) $request->input('search', ''));

        if ($search === '') {
            return;
        }

        $needle = mb_strtolower($search);
        $matchedTypes = collect(EntityType::cases())
            ->filter(fn (EntityType $type) => str_contains(mb_strtolower($type->label()), $needle)
                || str_contains(mb_strtolower($type->value), $needle))
            ->map(fn (EntityType $type) => $type->value)
            ->values()
            ->all();

        $query->where(function (Builder $q) use ($search, $matchedTypes) {
            $q->where('key', 'like', "%{$search}%")
                ->orWhere('label', 'like', "%{$search}%");

            if ($matchedTypes !== []) {
                $q->orWhereIn('entity_type', $matchedTypes);
            }
        });
    }
}
