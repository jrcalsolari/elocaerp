<?php

namespace App\Models;

use Illuminate\Support\Str;

class EmailTemplate extends Model
{
    protected $fillable = [
        'uuid',
        'name',
        'subject',
        'body',
        'event',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }
}
