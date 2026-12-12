<?php

namespace App\Models\Concerns;

use App\Support\Organization\LocationAccess;
use Illuminate\Database\Eloquent\Builder;

trait ScopesByWarehouseAccess
{
    protected static function bootScopesByWarehouseAccess(): void
    {
        static::addGlobalScope('location_warehouse', function (Builder $builder) {
            if (! LocationAccess::shouldApplyScopes()) {
                return;
            }

            $access = app()->bound(LocationAccess::class)
                ? app(LocationAccess::class)
                : LocationAccess::resolveForAuthenticatedUser();
            $column = property_exists(static::class, 'locationAccessWarehouseColumn')
                ? static::$locationAccessWarehouseColumn
                : 'warehouse_id';

            $access->constrainWarehouseColumn($builder, $builder->getModel()->qualifyColumn($column));
        });
    }
}
