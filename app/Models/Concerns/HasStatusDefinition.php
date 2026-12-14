<?php

namespace App\Models\Concerns;

use App\Enums\StatusCategory;
use App\Models\CommercialDocument;
use App\Models\StatusDefinition;
use App\Services\Status\RecordStatusSynchronizer;
use App\Support\Status\BaseState;
use App\Support\Status\Modules\CommercialDocumentBackedStatusModule;
use App\Support\Status\StatusBehaviorResolver;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro com situação: `status` guarda o estado base (motor) e `status_definition_id`
 * a situação escolhida (status_definitions). Mantém o par coerente e alimenta o histórico.
 *
 * @mixin Model
 */
trait HasStatusDefinition
{
    public static function bootHasStatusDefinition(): void
    {
        static::saving(function (Model $record): void {
            app(RecordStatusSynchronizer::class)->beforeSave($record);
        });

        static::saved(function (Model $record): void {
            app(RecordStatusSynchronizer::class)->afterSave($record);
        });
    }

    public function initializeHasStatusDefinition(): void
    {
        if (! in_array('status_definition_id', $this->fillable, true) && $this->fillable !== []) {
            $this->fillable[] = 'status_definition_id';
        }
    }

    /**
     * @return BelongsTo<StatusDefinition, $this>
     */
    public function statusDefinition(): BelongsTo
    {
        return $this->belongsTo(StatusDefinition::class);
    }

    /**
     * Situação efetiva do registro (catálogo em cache; não dispara consulta por registro).
     */
    public function situation(): ?StatusDefinition
    {
        return app(StatusBehaviorResolver::class)->definitionForRecord($this);
    }

    public function situationLabel(): string
    {
        return (string) ($this->situation()?->label ?? $this->statusKeyForSituation() ?? '');
    }

    public function situationColor(): ?string
    {
        return $this->situation()?->color;
    }

    public function statusBaseState(): ?BaseState
    {
        $module = app(StatusModuleRegistry::class)->forRecord($this);
        $key = $this->statusKeyForSituation();

        return $module === null || $key === null ? null : $module->baseState($key);
    }

    public function statusCategory(): ?StatusCategory
    {
        return $this->statusBaseState()?->category;
    }

    public function statusBlocksEditing(): bool
    {
        return app(StatusBehaviorResolver::class)->recordBlocksEditing($this);
    }

    /**
     * Filtra por categoria universal (A fazer, Em andamento, Concluído, Cancelado).
     */
    public function scopeWhereStatusCategory(Builder $query, StatusCategory|string ...$categories): Builder
    {
        $wanted = array_map(
            fn (StatusCategory|string $category) => $category instanceof StatusCategory ? $category : StatusCategory::from($category),
            $categories,
        );
        $registry = app(StatusModuleRegistry::class);
        $table = $this->getTable();
        $basesOf = fn ($module): array => collect($module->baseStates())
            ->filter(fn (BaseState $base) => in_array($base->category, $wanted, true))
            ->map(fn (BaseState $base) => $base->key)
            ->values()
            ->all();

        if (! $this instanceof CommercialDocument) {
            $module = $registry->forRecord($this);

            return $module === null ? $query : $query->whereIn("{$table}.status", $basesOf($module) ?: ['__none__']);
        }

        return $query->where(function (Builder $inner) use ($registry, $basesOf, $table) {
            foreach ($registry->all() as $module) {
                if (! $module instanceof CommercialDocumentBackedStatusModule || $module->documentTypes() === []) {
                    continue;
                }

                $inner->orWhere(fn (Builder $byModule) => $byModule
                    ->whereIn("{$table}.type", $module->documentTypes())
                    ->whereIn("{$table}.status", $basesOf($module) ?: ['__none__']));
            }
        });
    }

    /**
     * Filtra por situação (id, chave da situação ou o próprio model).
     */
    public function scopeWhereSituation(Builder $query, StatusDefinition|string $situation): Builder
    {
        $table = $this->getTable();

        if ($situation instanceof StatusDefinition) {
            return $query->where("{$table}.status_definition_id", $situation->getKey());
        }

        return $query->where(function (Builder $inner) use ($situation, $table) {
            $inner->where("{$table}.status_definition_id", $situation)
                ->orWhereIn("{$table}.status_definition_id", StatusDefinition::query()->select('id')->where('key', $situation));
        });
    }

    private function statusKeyForSituation(): ?string
    {
        $status = $this->getAttribute('status');

        if ($status instanceof \BackedEnum) {
            return (string) $status->value;
        }

        return $status === null || $status === '' ? null : (string) $status;
    }
}
