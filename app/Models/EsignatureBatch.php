<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EsignatureBatch extends Model
{
    protected $fillable = [
        'uuid',
        'commercial_document_id',
        'provider',
        'status',
        'external_id',
        'signers',
        'sent_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'signers' => 'array',
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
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
