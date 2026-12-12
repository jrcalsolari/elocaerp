<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class Attachment extends Model
{
    protected $fillable = [
        'uuid',
        'attachable_type',
        'attachable_id',
        'disk',
        'path',
        'filename',
        'mime_type',
        'size',
        'collection',
    ];

    protected $appends = [
        'url',
        'is_image',
        'is_pdf',
    ];

    protected static function booted(): void
    {
        static::creating(function (Attachment $attachment) {
            if (empty($attachment->uuid)) {
                $attachment->uuid = (string) Str::uuid();
            }

            if (empty($attachment->collection)) {
                $attachment->collection = 'default';
            }
        });
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function getUrlAttribute(): ?string
    {
        if (! $this->path) {
            return null;
        }

        return route('attachments.download', $this);
    }

    public function getIsImageAttribute(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function getIsPdfAttribute(): bool
    {
        return $this->mime_type === 'application/pdf'
            || str_ends_with(strtolower((string) $this->filename), '.pdf');
    }
}
