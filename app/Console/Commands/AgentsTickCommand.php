<?php

namespace App\Console\Commands;

use App\Services\Automation\AgentIntervalTickService;
use Illuminate\Console\Command;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use Stancl\Tenancy\Concerns\TenantAwareCommand;

class AgentsTickCommand extends Command
{
    use HasATenantsOption;
    use TenantAwareCommand;

    protected $signature = 'agents:tick {--tenants=*}';

    protected $description = 'Avalia gatilhos por intervalo e horário dos agentes';

    public function handle(AgentIntervalTickService $tick): int
    {
        $tick->tick();

        return self::SUCCESS;
    }
}
