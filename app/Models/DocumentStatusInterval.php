<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DocumentStatusInterval extends Model
{
    protected $table = 'document_status_intervals';

    protected $fillable = [
        'entity_type',
        'subject_type',
        'subject_id',
        'commercial_document_id',
        'status',
        'status_definition_id',
        'status_transition_id',
        'comment',
        'sla_alerted_at',
        'entered_at',
        'exited_at',
        'duration_seconds',
        'entered_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'entered_at' => 'datetime',
            'exited_at' => 'datetime',
            'sla_alerted_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<StatusDefinition, $this>
     */
    public function statusDefinition(): BelongsTo
    {
        return $this->belongsTo(StatusDefinition::class);
    }

    /**
     * @return BelongsTo<StatusTransition, $this>
     */
    public function statusTransition(): BelongsTo
    {
        return $this->belongsTo(StatusTransition::class);
    }

    public function isOpen(): bool
    {
        return $this->exited_at === null;
    }
}
