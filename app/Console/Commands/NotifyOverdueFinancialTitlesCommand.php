<?php

namespace App\Console\Commands;

use App\Jobs\Notifications\DispatchOverdueFinancialTitleNotificationsJob;
use App\Models\Tenant;
use Illuminate\Console\Command;

class NotifyOverdueFinancialTitlesCommand extends Command
{
    protected $signature = 'notifications:overdue-titles {tenant? : ID do tenant}';

    protected $description = 'Dispara notificações in-app de títulos vencidos por tenant';

    public function handle(): int
    {
        $query = Tenant::query();

        if ($this->argument('tenant')) {
            $query->whereKey($this->argument('tenant'));
        }

        $tenants = $query->pluck('id');

        foreach ($tenants as $tenantId) {
            DispatchOverdueFinancialTitleNotificationsJob::dispatch((string) $tenantId);
            $this->line("Enfileirado tenant {$tenantId}");
        }

        return self::SUCCESS;
    }
}
