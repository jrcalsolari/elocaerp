<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConstrutorPageFile extends Model
{
    protected $fillable = [
        'page_id',
        'path',
        'content',
        'hash',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(ConstrutorPage::class, 'page_id');
    }

    public static function hashContent(string $content): string
    {
        return hash('sha256', $content);
    }
}
