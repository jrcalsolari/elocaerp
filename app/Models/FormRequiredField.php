<?php

namespace App\Models;

use App\Enums\EntityType;

class FormRequiredField extends Model
{
    protected $fillable = [
        'entity_type',
        'scope',
        'field_key',
    ];

    protected function casts(): array
    {
        return [
            'entity_type' => EntityType::class,
        ];
    }
}
