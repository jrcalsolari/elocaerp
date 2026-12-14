<?php

namespace App\Models;

use App\Models\Concerns\HasStatusDefinition;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldPending extends Model
{
    use HasStatusDefinition;

    protected $table = 'field_pendings';

    protected $fillable = [
        'commercial_document_id',
        'field_visit_id',
        'asset_id',
        'title',
        'description',
        'status',
        'visible_to_customer',
        'due_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'visible_to_customer' => 'boolean',
            'due_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'commercial_document_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
