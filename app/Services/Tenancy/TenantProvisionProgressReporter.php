<?php

namespace App\Services\Tenancy;

use App\Enums\TenantProvisionStatus;
use App\Events\Realtime\TenantProvisionProgressed;
use App\Models\Tenant;

class TenantProvisionProgressReporter
{
    public function __construct(
        private readonly string $tenantId,
        private readonly ?string $viewerTenantId,
    ) {}

    public function update(
        int $percent,
        string $step,
        TenantProvisionStatus $status = TenantProvisionStatus::Provisioning,
        ?string $error = null,
    ): void {
        $percent = max(0, min(100, $percent));
        $stepLabel = self::labelFor($step);

        Tenant::query()->whereKey($this->tenantId)->update([
            'provision_status' => $status->value,
            'provision_progress' => $percent,
            'provision_step' => $step,
            'provision_error' => $error,
        ]);

        if (! filled($this->viewerTenantId)) {
            return;
        }

        TenantProvisionProgressed::dispatch($this->viewerTenantId, [
            'tenant_id' => $this->tenantId,
            'status' => $status->value,
            'status_label' => $status->label(),
            'progress' => $percent,
            'step' => $step,
            'step_label' => $stepLabel,
            'error' => $error,
        ]);
    }

    public static function labelFor(string $step): string
    {
        if (str_starts_with($step, 'migration:')) {
            return 'Migration '.substr($step, 11);
        }

        return match ($step) {
            'queued' => 'Na fila',
            'creating_database' => 'Criando banco de dados',
            'migrating' => 'Executando migrations',
            'seeding' => 'Carregando dados iniciais',
            'ready' => 'Empresa pronta',
            'failed' => 'Falha no provisionamento',
            default => $step,
        };
    }

    public function stepLabel(string $step): string
    {
        return self::labelFor($step);
    }
}
