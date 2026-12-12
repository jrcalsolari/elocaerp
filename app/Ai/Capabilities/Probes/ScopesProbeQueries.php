<?php

namespace App\Ai\Capabilities\Probes;

use App\Support\Organization\LocationAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Restringe as consultas dos probes às filiais/depósitos que o usuário pode acessar,
 * do mesmo jeito que o QueryErpDataTool faz.
 */
trait ScopesProbeQueries
{
    protected function table(string $table): Builder
    {
        return DB::table($table);
    }

    protected function scopeBranches(Builder $query, string $column): Builder
    {
        return $this->scopeLocation($query, $column, 'branch');
    }

    protected function scopeWarehouses(Builder $query, string $column): Builder
    {
        return $this->scopeLocation($query, $column, 'warehouse');
    }

    protected function today(): string
    {
        return now()->toDateString();
    }

    protected function money(float|int|string|null $value): string
    {
        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }

    private function scopeLocation(Builder $query, string $column, string $kind): Builder
    {
        if (! LocationAccess::shouldApplyScopes()) {
            return $query;
        }

        $access = app()->bound(LocationAccess::class)
            ? app(LocationAccess::class)
            : LocationAccess::resolveForAuthenticatedUser();

        if ($access->hasFullAccess()) {
            return $query;
        }

        $ids = ($kind === 'branch' ? $access->branchIds() : $access->warehouseIds()) ?? [];

        return $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn($column, $ids);
    }
}
