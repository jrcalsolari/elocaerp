<?php

namespace App\Support\Organization;

use App\Models\Branch;
use App\Models\Warehouse;

class OrganizationCatalog
{
    /**
     * @return list<array{id: string, name: string, is_main: bool, warehouses: list<array{id: string, name: string, branch_id: string}>}>
     */
    public static function branchesWithWarehouses(bool $activeOnly = true): array
    {
        $branchQuery = Branch::query()->orderBy('name');

        if ($activeOnly) {
            $branchQuery->where('active', true);
        }

        LocationAccess::resolveForAuthenticatedUser()->constrainBranches($branchQuery);

        $branches = $branchQuery->get(['id', 'name', 'is_main']);

        $warehouseQuery = Warehouse::query()->orderBy('name');

        if ($activeOnly) {
            $warehouseQuery->where('active', true);
        }

        LocationAccess::resolveForAuthenticatedUser()->constrainWarehouses($warehouseQuery);

        $warehousesByBranch = $warehouseQuery
            ->get(['id', 'name', 'branch_id'])
            ->groupBy('branch_id');

        return $branches->map(function (Branch $branch) use ($warehousesByBranch) {
            $warehouses = ($warehousesByBranch->get($branch->id) ?? collect())
                ->map(fn (Warehouse $w) => [
                    'id' => (string) $w->id,
                    'name' => $w->name,
                    'branch_id' => (string) $w->branch_id,
                ])
                ->values()
                ->all();

            return [
                'id' => (string) $branch->id,
                'name' => $branch->name,
                'is_main' => (bool) $branch->is_main,
                'warehouses' => $warehouses,
            ];
        })->values()->all();
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function branches(bool $activeOnly = true): array
    {
        $query = Branch::query()->orderBy('name');

        if ($activeOnly) {
            $query->where('active', true);
        }

        LocationAccess::resolveForAuthenticatedUser()->constrainBranches($query);

        return $query->get(['id', 'name'])
            ->map(fn (Branch $b) => ['id' => (string) $b->id, 'name' => $b->name])
            ->all();
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function warehouses(bool $activeOnly = true): array
    {
        $query = Warehouse::query()->orderBy('name');

        if ($activeOnly) {
            $query->where('active', true);
        }

        LocationAccess::resolveForAuthenticatedUser()->constrainWarehouses($query);

        return $query->get(['id', 'name'])
            ->map(fn (Warehouse $w) => ['id' => (string) $w->id, 'name' => $w->name])
            ->all();
    }
}
