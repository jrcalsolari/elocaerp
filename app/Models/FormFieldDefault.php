<?php

namespace App\Models;

use App\Enums\EntityType;

class FormFieldDefault extends Model
{
    protected $fillable = [
        'entity_type',
        'scope',
        'field_key',
        'audience',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'entity_type' => EntityType::class,
            'value' => 'array',
        ];
    }
}
