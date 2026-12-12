<?php

namespace App\Models;

use App\Support\Field\FieldActivityColor;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FieldActivityType extends Model
{
    protected $fillable = [
        'name',
        'color',
        'default_duration_minutes',
        'rules',
        'skill_ids',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'skill_ids' => 'array',
            'archived_at' => 'datetime',
        ];
    }

    protected function color(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => FieldActivityColor::hex($value),
            set: fn (?string $value): string => FieldActivityColor::hex($value),
        );
    }

    public function visits(): HasMany
    {
        return $this->hasMany(FieldVisit::class);
    }
}
