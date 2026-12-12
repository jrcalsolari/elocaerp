<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalDocumentEvent extends Model
{
    protected $fillable = [
        'fiscal_document_id', 'event_type', 'status', 'protocol', 'xml_content', 'metadata',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function fiscalDocument(): BelongsTo
    {
        return $this->belongsTo(FiscalDocument::class);
    }
}
