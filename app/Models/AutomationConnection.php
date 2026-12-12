<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AutomationConnection extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'catalog_key',
        'name',
        'base_url',
        'auth_type',
        'credentials',
        'timeout_seconds',
        'enabled',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'enabled' => 'boolean',
        ];
    }

    public function actions(): HasMany
    {
        return $this->hasMany(AutomationConnectionAction::class);
    }
}
