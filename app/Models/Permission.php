<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Permission as SpatiePermission;

class Permission extends SpatiePermission
{
    use HasUuids;

    public function getConnectionName(): ?string
    {
        return tenancy()->initialized ? null : 'central';
    }
}
