<?php

namespace App\Models;

use App\Enums\EntityType;
use App\Enums\StatusCategory;
use App\Support\Status\BaseState;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Situação de um módulo, configurável pelo tenant. Aponta para um estado base do sistema
 * (base_status, definido em App\Support\Status\Modules) e herda as capacidades dele.
 */
class StatusDefinition extends Model
{
    use LogsActivity;

    protected $fillable = [
        'entity_type',
        'key',
        'base_status',
        'category',
        'is_system',
        'is_base_default',
        'is_initial',
        'needs_review',
        'behaviors',
        'label',
        'description',
        'color',
        'icon',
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
            'category' => StatusCategory::class,
            'is_system' => 'boolean',
            'is_base_default' => 'boolean',
            'is_initial' => 'boolean',
            'needs_review' => 'boolean',
            'behaviors' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'affects_stock' => 'boolean',
            'affects_financial' => 'boolean',
            'blocks_editing' => 'boolean',
            'show_in_listing' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $flush = fn () => app(StatusCatalogRepository::class)->flush();

        static::saved($flush);
        static::deleted($flush);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('status_workflow')
            ->logOnly([
                'label', 'description', 'color', 'icon', 'base_status', 'is_active', 'is_initial',
                'is_base_default', 'behaviors', 'sort_order',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return HasMany<StatusTransition, $this>
     */
    public function outgoingTransitions(): HasMany
    {
        return $this->hasMany(StatusTransition::class, 'from_status_definition_id');
    }

    /**
     * @return HasMany<StatusTransition, $this>
     */
    public function incomingTransitions(): HasMany
    {
        return $this->hasMany(StatusTransition::class, 'to_status_definition_id');
    }

    public function entityTypeValue(): string
    {
        return $this->entity_type instanceof EntityType ? $this->entity_type->value : (string) $this->entity_type;
    }

    public function module(): ?StatusModuleDefinition
    {
        return app(StatusModuleRegistry::class)->find($this->entityTypeValue());
    }

    /**
     * Estado base efetivo (situações antigas sem base_status usam a própria chave).
     */
    public function baseKey(): string
    {
        return (string) ($this->base_status ?: $this->key);
    }

    public function baseState(): ?BaseState
    {
        return $this->module()?->baseState($this->baseKey());
    }

    public function resolvedCategory(): ?StatusCategory
    {
        return $this->category ?? $this->baseState()?->category;
    }

    /**
     * Valor efetivo de um comportamento (travado pela base, configurado ou padrão).
     */
    public function behaviorValue(string $key): mixed
    {
        $module = $this->module();
        $behavior = $module?->behavior($key);
        $base = $this->baseState();
        $configured = ($this->behaviors ?? [])[$key] ?? null;

        if ($behavior === null || $base === null) {
            return $configured;
        }

        return $behavior->resolve($base, $configured);
    }

    public function scopeForEntity(Builder $query, EntityType|string $entityType): Builder
    {
        return $query->where('entity_type', $entityType instanceof EntityType ? $entityType->value : $entityType);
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
