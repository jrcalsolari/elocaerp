<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Substitution extends Model
{
    protected $fillable = [
        'uuid',
        'commercial_document_id',
        'original_asset_id',
        'replacement_asset_id',
        'status',
        'substituted_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'substituted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'commercial_document_id');
    }
}
