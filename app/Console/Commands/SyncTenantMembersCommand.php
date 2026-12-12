<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Tenancy\TenantMemberSyncService;
use Illuminate\Console\Command;

class SyncTenantMembersCommand extends Command
{
    protected $signature = 'tenants:sync-members {tenant?}';

    protected $description = 'Sincroniza espelho tenant_members a partir do central';

    public function handle(TenantMemberSyncService $sync): int
    {
        $tenantId = $this->argument('tenant');

        $tenants = $tenantId
            ? Tenant::query()->whereKey($tenantId)->get()
            : Tenant::query()->get();

        foreach ($tenants as $tenant) {
            $count = $sync->backfillTenant($tenant);
            $this->info("{$tenant->id}: {$count} membro(s) sincronizado(s).");
        }

        return self::SUCCESS;
    }
}
