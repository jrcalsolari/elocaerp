<?php

namespace App\Console\Commands;

use App\Services\Automation\AgentCatalogInstaller;
use Illuminate\Console\Command;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use Stancl\Tenancy\Concerns\TenantAwareCommand;

class AgentsSyncCatalogInstructionsCommand extends Command
{
    use HasATenantsOption;
    use TenantAwareCommand;

    protected $signature = 'agents:sync-catalog-instructions {--tenants=*}';

    protected $description = 'Atualiza as instruções dos agentes de catálogo com o texto padrão vigente';

    public function handle(AgentCatalogInstaller $installer): int
    {
        $updated = $installer->syncCatalogInstructions();
        $this->info("Atualizadas instruções de {$updated} agente(s) de catálogo.");

        return self::SUCCESS;
    }
}
