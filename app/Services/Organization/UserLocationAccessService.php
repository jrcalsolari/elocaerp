<?php

namespace App\Services\Organization;

use App\Models\Branch;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Authorization\SystemRoles;
use App\Support\Organization\LocationAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserLocationAccessService
{
    /**
     * @param  array{location_access?: string, branch_ids?: list<string>, warehouse_ids?: list<string>}  $payload
     */
    public function syncForMember(TenantMember $member, User $user, array $payload, string $roleName, User $actor): void
    {
        if ($user->isMaster()) {
            return;
        }

        $access = $payload['location_access'] ?? LocationAccess::defaultLocationAccessForRole($roleName);

        if ($roleName === SystemRoles::ADMIN && ! array_key_exists('location_access', $payload)) {
            $access = 'all';
        }

        $actorAccess = LocationAccess::resolveForUser($actor);

        if (! $actorAccess->hasFullAccess() && $access === 'all') {
            throw ValidationException::withMessages([
                'location_access' => 'Você não pode conceder acesso a todas as filiais e depósitos fora do seu próprio escopo.',
            ]);
        }

        if ($access === 'all') {
            $member->update(['location_access' => 'all']);
            $member->branches()->detach();
            $member->warehouses()->detach();

            return;
        }

        $branchIds = collect($payload['branch_ids'] ?? [])->map(fn ($id) => (string) $id)->unique()->values();
        $warehouseIds = collect($payload['warehouse_ids'] ?? [])->map(fn ($id) => (string) $id)->unique()->values();

        if ($branchIds->isEmpty() || $warehouseIds->isEmpty()) {
            throw ValidationException::withMessages([
                'branch_ids' => 'Selecione ao menos uma filial e um depósito.',
            ]);
        }

        if (! $actorAccess->hasFullAccess()) {
            $allowedBranchIds = $actorAccess->branchIds() ?? [];
            $allowedWarehouseIds = $actorAccess->warehouseIds() ?? [];

            if ($branchIds->diff($allowedBranchIds)->isNotEmpty() || $warehouseIds->diff($allowedWarehouseIds)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'branch_ids' => 'Você não pode conceder acesso a filiais ou depósitos fora do seu próprio escopo.',
                ]);
            }
        }

        $validBranchIds = Branch::query()->whereIn('id', $branchIds)->pluck('id')->map(fn ($id) => (string) $id);
        $validWarehouses = Warehouse::query()
            ->whereIn('id', $warehouseIds)
            ->whereIn('branch_id', $validBranchIds)
            ->get(['id', 'branch_id']);

        if ($validWarehouses->count() !== $warehouseIds->count()) {
            throw ValidationException::withMessages([
                'warehouse_ids' => 'Alguns depósitos não pertencem às filiais selecionadas.',
            ]);
        }

        DB::transaction(function () use ($member, $validBranchIds, $validWarehouses) {
            $member->update(['location_access' => 'restricted']);
            $member->branches()->sync($validBranchIds->all());
            $member->warehouses()->sync($validWarehouses->pluck('id')->all());
        });
    }

    /**
     * @return array{location_access: string, branch_ids: list<string>, warehouse_ids: list<string>}
     */
    public function payloadForMember(TenantMember $member, User $user): array
    {
        if ($user->isMaster() || $member->location_access === 'all') {
            return [
                'location_access' => 'all',
                'branch_ids' => [],
                'warehouse_ids' => [],
            ];
        }

        return [
            'location_access' => 'restricted',
            'branch_ids' => $member->branches()->pluck('branches.id')->map(fn ($id) => (string) $id)->all(),
            'warehouse_ids' => $member->warehouses()->pluck('warehouses.id')->map(fn ($id) => (string) $id)->all(),
        ];
    }
}
