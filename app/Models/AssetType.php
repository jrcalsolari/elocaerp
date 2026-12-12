<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AssetType extends Model
{
    protected $fillable = [
        'key',
        'name',
        'field_groups',
        'sort_order',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'field_groups' => 'array',
            'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AssetType $type) {
            if (empty($type->id)) {
                $type->id = (string) Str::uuid();
            }
        });
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }
}
