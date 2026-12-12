<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldVisitSignature extends Model
{
    protected $fillable = [
        'field_visit_id',
        'role',
        'signer_name',
        'signature',
        'signed_at',
    ];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }
}
