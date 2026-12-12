<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Field\FieldLicenseSnapshotService;
use Illuminate\Console\Command;

class SyncFieldLicenseSnapshotsCommand extends Command
{
    protected $signature = 'field:sync-license-snapshots {--tenant=}';

    protected $description = 'Atualiza contagem de licenças Field ativas no cadastro master (billing)';

    public function handle(FieldLicenseSnapshotService $snapshots): int
    {
        $tenantId = $this->option('tenant');

        if (is_string($tenantId) && $tenantId !== '') {
            $tenant = Tenant::query()->findOrFail($tenantId);
            $active = $snapshots->refreshTenant($tenant);
            $this->info("Tenant {$tenantId}: {$active} licença(s) ativa(s).");

            return self::SUCCESS;
        }

        $result = $snapshots->refreshAll();
        $this->info("Snapshots atualizados em {$result['tenants']} tenant(s); total {$result['licenses']} licença(s) ativas.");

        return self::SUCCESS;
    }
}
