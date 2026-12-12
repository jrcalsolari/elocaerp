<?php

namespace App\Models;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomFieldDefinition extends Model
{
    protected $fillable = [
        'entity_type',
        'scope',
        'key',
        'label',
        'type',
        'options',
        'rules',
        'group',
        'sort_order',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'entity_type' => EntityType::class,
            'scope' => FormRequiredScope::class,
            'options' => 'array',
            'rules' => 'array',
            'active' => 'boolean',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }
}
