<?php

namespace App\Models;

use App\Enums\EntityType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomFieldValue extends Model
{
    protected $fillable = [
        'entity_type',
        'entity_id',
        'custom_field_definition_id',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'entity_type' => EntityType::class,
            'value' => 'array',
        ];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(CustomFieldDefinition::class, 'custom_field_definition_id');
    }
}
