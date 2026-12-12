<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesChannel extends Model
{
    protected $fillable = ['name', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /**
     * @return Collection<int, self>
     */
    public static function activeCatalog(): Collection
    {
        return static::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CommercialDocument::class);
    }
}
