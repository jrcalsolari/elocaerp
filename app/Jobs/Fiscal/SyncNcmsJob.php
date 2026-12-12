<?php

namespace App\Jobs\Fiscal;

use App\Events\Realtime\NcmCatalogSynced;
use App\Models\Tenant;
use App\Services\Fiscal\NcmSyncService;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncNcmsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 3;

    public int $uniqueFor = 660;

    public function __construct(public string $tenantId) {}

    public function uniqueId(): string
    {
        return $this->tenantId;
    }

    /**
     * Lock na tabela cache_locks da conexão central, visível para toda instância.
     */
    public function uniqueVia(): Repository
    {
        return Cache::store('locks');
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [15, 60];
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            function (object $job, callable $next): mixed {
                if (tenancy()->initialized) {
                    tenancy()->end();
                }

                $lock = Cache::store('locks')->lock('ncm-sync:'.$this->tenantId, 660);

                if (! $lock->get()) {
                    return null;
                }

                try {
                    return $next($job);
                } finally {
                    $lock->release();
                }
            },
        ];
    }

    public function handle(NcmSyncService $syncService): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        tenancy()->initialize($tenant);

        $stats = $syncService->sync();

        NcmCatalogSynced::dispatch(
            $this->tenantId,
            'completed',
            sprintf(
                'Sincronização concluída: %d criados, %d atualizados, %d restaurados, %d removidos.',
                $stats['created'],
                $stats['updated'],
                $stats['restored'],
                $stats['removed'],
            ),
            $stats,
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('ncm.sync.failed', [
            'tenant_id' => $this->tenantId,
            'exception' => $exception,
        ]);

        NcmCatalogSynced::dispatch(
            $this->tenantId,
            'failed',
            'Não foi possível sincronizar os NCMs. Tente novamente.',
        );
    }
}
