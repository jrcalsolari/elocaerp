<?php

namespace App\Console\Commands;

use App\Services\Fiscal\BillingRecurringService;
use Illuminate\Console\Command;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use Stancl\Tenancy\Concerns\TenantAwareCommand;

class ProcessRecurringBillingCommand extends Command
{
    use HasATenantsOption;
    use TenantAwareCommand;

    protected $signature = 'billing:process-recurring';

    protected $description = 'Gera ciclos pendentes e faturas conforme dias antes do vencimento (paridade GestãoClick)';

    public function handle(BillingRecurringService $service): int
    {
        $stats = $service->process();

        $this->info("Ciclos criados: {$stats['cycles_created']}");
        $this->info("Faturas geradas: {$stats['invoices_generated']}");

        foreach ($stats['errors'] as $error) {
            $this->warn($error);
        }

        return $stats['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
