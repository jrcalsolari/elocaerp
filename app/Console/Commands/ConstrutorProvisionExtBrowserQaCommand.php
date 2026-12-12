<?php

namespace App\Console\Commands;

use App\Construtor\Support\ExtBrowserQaProvisioner;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;

class ConstrutorProvisionExtBrowserQaCommand extends Command
{
    protected $signature = 'construtor:provision-ext-browser-qa
                            {--tenant=demo : ID do tenant}
                            {--scenario=* : E01–E12 (vazio = todos)}
                            {--publish : Publica no menu Relatórios}';

    protected $description = 'Provisiona telas exploratórias E01–E12 com schema ext e TSX validado (QA browser)';

    public function handle(ExtBrowserQaProvisioner $provisioner): int
    {
        $tenantId = (string) $this->option('tenant');
        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            $this->error("Tenant {$tenantId} não encontrado.");

            return self::FAILURE;
        }

        $scenarioFilter = array_values(array_filter((array) $this->option('scenario')));
        $scenarios = $scenarioFilter === []
            ? $provisioner->scenarioIds()
            : $scenarioFilter;

        tenancy()->initialize($tenant);

        $admin = User::query()->where('email', 'admin@gestaohub.test')->first();

        if ($admin === null) {
            $this->error('Usuário admin@gestaohub.test não encontrado no tenant.');

            tenancy()->end();

            return self::FAILURE;
        }

        $publish = (bool) $this->option('publish');

        foreach ($scenarios as $scenarioId) {
            try {
                $result = $provisioner->provision((string) $scenarioId, $admin, $publish);
                $page = $result['page'];
                $this->info("{$scenarioId}: OK — {$page->name} ({$page->id}) slug={$page->slug}");
            } catch (\Throwable $exception) {
                $this->error("{$scenarioId}: {$exception->getMessage()}");
            }
        }

        tenancy()->end();

        return self::SUCCESS;
    }
}
