<?php

namespace App\Console\Commands;

use App\Services\Automation\AgentCatalogInstaller;
use Illuminate\Console\Command;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use Stancl\Tenancy\Concerns\TenantAwareCommand;

class AgentsInstallDefaultsCommand extends Command
{
    use HasATenantsOption;
    use TenantAwareCommand;

    protected $signature = 'agents:install-defaults {--tenants=*}';

    protected $description = 'Instala agentes e fluxos padrão (inativos) nos tenants';

    public function handle(AgentCatalogInstaller $installer): int
    {
        $created = $installer->installMissing();
        $this->info("Criados {$created} agente(s) padrão (inativos).");

        return self::SUCCESS;
    }
}
