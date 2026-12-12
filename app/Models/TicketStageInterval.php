<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketStageInterval extends Model
{
    protected $fillable = [
        'commercial_document_id',
        'status',
        'entered_at',
        'exited_at',
        'duration_seconds',
        'entered_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'entered_at' => 'datetime',
            'exited_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class);
    }

    public function isOpen(): bool
    {
        return $this->exited_at === null;
    }
}
