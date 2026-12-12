<?php

namespace App\Models\Concerns;

use App\Support\Organization\LocationAccess;
use Illuminate\Database\Eloquent\Builder;

trait ScopesByBranchAccess
{
    protected static function bootScopesByBranchAccess(): void
    {
        static::addGlobalScope('location_branch', function (Builder $builder) {
            if (! LocationAccess::shouldApplyScopes()) {
                return;
            }

            $access = app()->bound(LocationAccess::class)
                ? app(LocationAccess::class)
                : LocationAccess::resolveForAuthenticatedUser();
            $column = property_exists(static::class, 'locationAccessBranchColumn')
                ? static::$locationAccessBranchColumn
                : 'branch_id';

            $access->constrainBranchColumn($builder, $builder->getModel()->qualifyColumn($column));
        });
    }
}
