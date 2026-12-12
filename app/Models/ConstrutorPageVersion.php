<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConstrutorPageVersion extends Model
{
    protected $fillable = [
        'page_id',
        'version',
        'schema',
        'prompt',
        'patch',
        'files_snapshot',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'schema' => 'array',
            'patch' => 'array',
            'files_snapshot' => 'array',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(ConstrutorPage::class, 'page_id');
    }
}
