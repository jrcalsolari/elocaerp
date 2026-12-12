<?php

namespace App\Models;

use App\Enums\EntityType;
use Illuminate\Database\Eloquent\Builder;

class StatusDefinition extends Model
{
    protected $fillable = [
        'entity_type',
        'key',
        'label',
        'color',
        'is_default',
        'is_active',
        'affects_stock',
        'affects_financial',
        'blocks_editing',
        'show_in_listing',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'entity_type' => EntityType::class,
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'affects_stock' => 'boolean',
            'affects_financial' => 'boolean',
            'blocks_editing' => 'boolean',
            'show_in_listing' => 'boolean',
        ];
    }

    /**
     * Busca da listagem de situações: chave, nome ou o nome do módulo (ex.: "locação").
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $needle = mb_strtolower($term);
        $matchedTypes = collect(EntityType::cases())
            ->filter(fn (EntityType $type) => str_contains(mb_strtolower($type->label()), $needle)
                || str_contains(mb_strtolower($type->value), $needle))
            ->map(fn (EntityType $type) => $type->value)
            ->values()
            ->all();

        return $query->where(function (Builder $inner) use ($term, $matchedTypes) {
            $inner->where('key', 'like', "%{$term}%")
                ->orWhere('label', 'like', "%{$term}%");

            if ($matchedTypes !== []) {
                $inner->orWhereIn('entity_type', $matchedTypes);
            }
        });
    }
}
