<?php

namespace App\Console\Commands;

use App\Services\Field\FieldLicenseBillingPipelineService;
use App\Services\Field\FieldLicenseBillingService;
use App\Services\Field\FieldLicenseSnapshotService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class IssueFieldLicenseBillingCommand extends Command
{
    protected $signature = 'field:issue-license-billing
        {--month=}
        {--dry-run}
        {--skip-snapshot}
        {--with-financial-titles}
        {--with-nfse}
        {--emit-nfse}
        {--full}';

    protected $description = 'Gera lançamentos de faturamento Field por licença ativa (plataforma master)';

    public function handle(
        FieldLicenseBillingService $billing,
        FieldLicenseSnapshotService $snapshots,
        FieldLicenseBillingPipelineService $pipeline,
    ): int {
        if (! $this->option('skip-snapshot')) {
            $this->info('Atualizando snapshots de licenças…');
            $result = $snapshots->refreshAll();
            $this->line("Tenants: {$result['tenants']}, licenças ativas: {$result['licenses']}");
        }

        $month = $this->option('month')
            ? Carbon::parse($this->option('month'))->startOfMonth()
            : now()->startOfMonth();

        $dryRun = (bool) $this->option('dry-run');
        $stats = $billing->issueForMonth($month, $dryRun);

        $prefix = $dryRun ? '[dry-run] ' : '';
        $this->info("{$prefix}Faturamento {$month->format('Y-m')}: {$stats['created']} lançamento(s), {$stats['skipped']} ignorado(s), total R$ ".number_format($stats['total_amount'], 2, ',', '.'));

        $full = (bool) $this->option('full');

        $withTitles = $full
            || (bool) $this->option('with-financial-titles')
            || (! $dryRun && config('field.license_billing_auto_financial_title'));

        $withNfse = $full
            || (bool) $this->option('with-nfse')
            || (! $dryRun && config('field.license_billing_auto_nfse'));

        $withEmit = $full
            || (bool) $this->option('emit-nfse')
            || (! $dryRun && config('field.license_billing_auto_emit_nfse'));

        if (($withTitles || $withNfse || $withEmit) && ! $dryRun) {
            $pipelineStats = $pipeline->processMonth($month, $withTitles, $withNfse, $withEmit);
            $this->info("Pipeline: {$pipelineStats['processed']} lançamento(s) processado(s) (título/NFS-e/emissão conforme flags).");
        }

        return self::SUCCESS;
    }
}
