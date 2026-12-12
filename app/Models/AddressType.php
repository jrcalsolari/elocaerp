<?php

namespace App\Models;

class AddressType extends Model
{
    protected $fillable = [
        'name',
        'active',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_primary' => 'boolean',
        ];
    }

    public static function primaryName(): string
    {
        return static::query()->where('is_primary', true)->value('name')
            ?? config('gestaohub.default_address_types.0', 'Principal');
    }

    public static function clearOtherPrimaries(?string $exceptId = null): void
    {
        static::query()
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->update(['is_primary' => false]);
    }
}
