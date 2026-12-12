<?php

namespace App\Models;

use App\Enums\CommercialDocumentType;
use App\Models\Concerns\OperationalCommercialDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inspection extends CommercialDocument
{
    use OperationalCommercialDocument;

    protected $table = 'commercial_documents';

    protected $appends = [
        'asset_label',
        'inspector_name',
        'inspected_at',
    ];

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('inspection', function (Builder $query) {
            $query->where('type', CommercialDocumentType::Inspection->value);
        });

        static::creating(function (self $model) {
            $model->type = CommercialDocumentType::Inspection;
        });

        static::saving(function (self $model) {
            if (array_key_exists('return_id', $model->attributes)) {
                if ($model->attributes['return_id'] !== null && $model->predecessor_id === null) {
                    $model->predecessor_id = $model->attributes['return_id'];
                }

                unset($model->attributes['return_id']);
            }

            if (array_key_exists('movement_id', $model->attributes)) {
                if ($model->attributes['movement_id'] !== null && $model->predecessor_id === null) {
                    $model->predecessor_id = $model->attributes['movement_id'];
                }

                unset($model->attributes['movement_id']);
            }

            if (array_key_exists('inspected_at', $model->attributes)) {
                $model->attributes['occurred_at'] = $model->attributes['inspected_at'];
                unset($model->attributes['inspected_at']);
            }
        });
    }

    /** @deprecated Use predecessor_id — alias de API/form */
    public function getReturnIdAttribute(): ?string
    {
        return $this->predecessor_id;
    }

    /** @deprecated Use occurred_at */
    public function getInspectedAtAttribute(): mixed
    {
        return $this->occurred_at;
    }

    /** @deprecated Use occurred_at */
    public function setInspectedAtAttribute(mixed $value): void
    {
        $this->attributes['occurred_at'] = $value;
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(InspectionChecklist::class, 'inspection_id');
    }

    public function damages(): HasMany
    {
        return $this->hasMany(Damage::class, 'inspection_id');
    }

    public function returnEntry(): BelongsTo
    {
        return $this->belongsTo(ReturnEntry::class, 'predecessor_id');
    }

    /** @deprecated Use returnEntry() */
    public function movement(): BelongsTo
    {
        return $this->returnEntry();
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function getAssetLabelAttribute(): ?string
    {
        $asset = $this->asset;

        if ($asset) {
            $label = $asset->serial_number ?: $asset->asset_tag ?: $asset->product?->name;

            if (filled($label)) {
                return $label;
            }
        }

        foreach ($this->returnEntry?->items ?? [] as $item) {
            $movementAsset = $item->asset;
            $label = $movementAsset?->serial_number
                ?: $movementAsset?->asset_tag
                ?: $item->product?->name;

            if (filled($label)) {
                return $label;
            }
        }

        return null;
    }

    public function getInspectorNameAttribute(): ?string
    {
        return $this->inspector?->name;
    }
}
