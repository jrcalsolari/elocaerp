<?php

namespace App\Models;

use App\Enums\TicketOccurrenceType;
use App\Enums\TicketOccurrenceVisibility;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketOccurrence extends Model
{
    use HasAttachments;

    protected $fillable = [
        'commercial_document_id',
        'type',
        'body',
        'user_id',
        'user_name',
        'visibility',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => TicketOccurrenceType::class,
            'visibility' => TicketOccurrenceVisibility::class,
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class);
    }
}
