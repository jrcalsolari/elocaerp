<?php

namespace App\Jobs\Status;

use App\Models\Tenant;
use App\Services\Status\StatusRecordBackfiller;
use App\Services\Status\StatusWorkflowProvisioner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Sincroniza situações/transições com os módulos do código e liga os registros às situações,
 * para um tenant. Idempotente e retomável: pode rodar de novo a qualquer momento.
 */
class BackfillTenantStatusesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    public int $uniqueFor = 1800;

    public function __construct(public string $tenantId) {}

    public function uniqueId(): string
    {
        return $this->tenantId;
    }

    /**
     * @return array{provision: array<string, mixed>, backfill: array<string, mixed>}|null
     */
    public function handle(StatusWorkflowProvisioner $provisioner, StatusRecordBackfiller $backfiller): ?array
    {
        $run = function () use ($provisioner, $backfiller): array {
            $report = [
                'provision' => $provisioner->provision(),
                'backfill' => $backfiller->backfill(),
            ];

            Log::info('status.backfill', ['tenant' => $this->tenantId] + $report);

            return $report;
        };

        if (tenancy()->initialized && tenant('id') === $this->tenantId) {
            return $run();
        }

        return Tenant::query()->find($this->tenantId)?->run($run);
    }
}
