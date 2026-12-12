<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerClassification extends Model
{
    protected $fillable = ['name', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function partners(): HasMany
    {
        return $this->hasMany(Partner::class);
    }
}
