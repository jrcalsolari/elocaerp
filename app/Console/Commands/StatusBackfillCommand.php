<?php

namespace App\Console\Commands;

use App\Jobs\Status\BackfillTenantStatusesJob;
use App\Models\Tenant;
use App\Services\Status\StatusRecordBackfiller;
use App\Services\Status\StatusWorkflowProvisioner;
use Illuminate\Console\Command;

class StatusBackfillCommand extends Command
{
    protected $signature = 'status:backfill
                            {--tenant=* : Tenants a processar (padrão: todos)}
                            {--sync : Executa agora, sem fila (mostra o relatório)}';

    protected $description = 'Sincroniza situações e transições com os módulos do código e liga os registros às situações (por tenant, na fila)';

    public function handle(): int
    {
        $tenantIds = $this->option('tenant') ?: Tenant::query()->pluck('id')->all();

        foreach ($tenantIds as $tenantId) {
            if (! $this->option('sync')) {
                BackfillTenantStatusesJob::dispatch((string) $tenantId);
                $this->line("Tenant {$tenantId}: enviado para a fila.");

                continue;
            }

            $report = (new BackfillTenantStatusesJob((string) $tenantId))
                ->handle(app(StatusWorkflowProvisioner::class), app(StatusRecordBackfiller::class));

            if ($report === null) {
                $this->warn("Tenant {$tenantId}: não encontrado.");

                continue;
            }

            $this->info("Tenant {$tenantId}:");
            $this->renderReport($report);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{provision: array<string, mixed>, backfill: array<string, mixed>}  $report
     */
    private function renderReport(array $report): void
    {
        $rows = [];

        foreach ($report['provision'] as $type => $provision) {
            $backfill = $report['backfill'][$type] ?? ['converted' => 0, 'linked' => 0, 'unknown' => []];
            $rows[] = [
                $type,
                $provision['created'],
                implode(', ', $provision['needs_review']) ?: '—',
                $provision['transitions'],
                $backfill['converted'],
                $backfill['linked'],
                collect($backfill['unknown'])->map(fn ($total, $key) => "{$key} ({$total})")->implode(', ') ?: '—',
            ];
        }

        $this->table(
            ['Módulo', 'Situações criadas', 'Precisam revisão', 'Transições', 'Convertidos', 'Ligados', 'Sem cadastro'],
            $rows,
        );
    }
}
