<?php

namespace App\Models;

use App\Enums\EntityType;
use App\Support\Status\StatusCatalogRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Aresta do workflow de situações de um módulo (de → para), com as regras para executá-la.
 * from_status_definition_id nulo = transição global (de qualquer situação).
 */
class StatusTransition extends Model
{
    use LogsActivity;

    protected $fillable = [
        'entity_type',
        'from_status_definition_id',
        'to_status_definition_id',
        'label',
        'required_permission',
        'required_fields',
        'condition_tql',
        'requires_comment',
        'requires_confirmation',
        'is_system',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'entity_type' => EntityType::class,
            'required_fields' => 'array',
            'requires_comment' => 'boolean',
            'requires_confirmation' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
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
                'from_status_definition_id', 'to_status_definition_id', 'label', 'required_permission',
                'required_fields', 'condition_tql', 'requires_comment', 'requires_confirmation', 'is_active',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<StatusDefinition, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(StatusDefinition::class, 'from_status_definition_id');
    }

    /**
     * @return BelongsTo<StatusDefinition, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(StatusDefinition::class, 'to_status_definition_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isGlobal(): bool
    {
        return $this->from_status_definition_id === null;
    }

    public function actionLabel(): string
    {
        return filled($this->label) ? (string) $this->label : (string) ($this->to?->label ?? '');
    }
}
