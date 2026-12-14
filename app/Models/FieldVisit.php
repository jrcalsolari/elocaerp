<?php

namespace App\Models;

use App\Models\Concerns\HasStatusDefinition;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class FieldVisit extends Model
{
    use HasStatusDefinition;

    protected $fillable = [
        'commercial_document_id',
        'field_activity_type_id',
        'partner_address_id',
        'sequence',
        'status',
        'scheduled_at',
        'responsible_technician_id',
        'delivery_received_at',
        'delivery_viewed_at',
        'return_of_visit_id',
        'impediment_notes',
        'sla_dispatch_due_at',
        'sla_on_site_due_at',
        'customer_signature',
        'signed_at',
        'archived_at',
        'traveled_km',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'sla_dispatch_due_at' => 'datetime',
            'sla_on_site_due_at' => 'datetime',
            'signed_at' => 'datetime',
            'delivery_received_at' => 'datetime',
            'delivery_viewed_at' => 'datetime',
            'archived_at' => 'datetime',
            'traveled_km' => 'float',
        ];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'commercial_document_id');
    }

    public function activityType(): BelongsTo
    {
        return $this->belongsTo(FieldActivityType::class, 'field_activity_type_id');
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(PartnerAddress::class, 'partner_address_id');
    }

    public function responsibleTechnician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'responsible_technician_id');
    }

    public function secondaryTechnicians(): BelongsToMany
    {
        return $this->belongsToMany(FieldTechnician::class, 'field_visit_secondary_technician');
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(FieldVisitStatusEvent::class);
    }

    public function returnOfVisit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'return_of_visit_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(FieldVisitAttachment::class);
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->orderByDesc('created_at');
    }
}
