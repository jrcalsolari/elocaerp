<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketDetail extends Model
{
    protected $fillable = [
        'commercial_document_id',
        'category',
        'priority',
        'channel',
        'assigned_to',
        'requester_name',
        'requester_email',
        'sla_policy_id',
        'operational_commitment_id',
        'first_response_due_at',
        'resolution_due_at',
        'first_responded_at',
        'resolved_at',
        'closed_at',
        'current_stage_entered_at',
        'reopen_count',
    ];

    protected function casts(): array
    {
        return [
            'category' => TicketCategory::class,
            'priority' => TicketPriority::class,
            'channel' => TicketChannel::class,
            'first_response_due_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'current_stage_entered_at' => 'datetime',
            'reopen_count' => 'integer',
        ];
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class);
    }

    public function slaPolicy(): BelongsTo
    {
        return $this->belongsTo(SlaPolicy::class);
    }

    public function operationalCommitment(): BelongsTo
    {
        return $this->belongsTo(OperationalCommitment::class);
    }
}
