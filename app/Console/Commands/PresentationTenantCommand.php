<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Organization\CompanyOnboardingService;
use App\Services\Organization\TenantSettingService;
use App\Services\Tenancy\TenantProvisioningService;
use App\Support\Onboarding\CompanyModuleCatalog;
use Database\Seeders\Demo\PresentationHistorySeeder;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Console\Command;

/**
 * Prepara as empresas usadas no vídeo de apresentação do produto:
 *
 * - `apresentacao`: empresa em operação (volume demo Obra Fácil + 12 meses de histórico financeiro);
 * - `implantacao`: empresa recém-contratada, vazia, para demonstrar o Implantador.
 *
 * Ambas são provisionadas pelo TenantProvisioningService, com todos os módulos ligados e o onboarding concluído.
 */
class PresentationTenantCommand extends Command
{
    protected $signature = 'demo:presentation-tenant
        {--fresh : Apaga e recria as empresas da apresentação}
        {--only= : Prepara só uma delas (apresentacao|implantacao)}';

    protected $description = 'Cria as empresas usadas no vídeo de apresentação (apresentacao e implantacao)';

    /**
     * @var array<string, array<string, mixed>>
     */
    private const COMPANIES = [
        'apresentacao' => [
            'name' => 'Obra Fácil Locações',
            'trade_name' => 'Obra Fácil',
            'person_type' => 'pj',
            'document' => '52.567.322/0002-00',
            'phone' => '(11) 3333-4400',
            'email' => 'matriz@obrafacil.com.br',
            'address' => [
                'street' => 'Av. Engenheiro Luís Carlos Berrini',
                'number' => '1500',
                'neighborhood' => 'Brooklin',
                'city' => 'São Paulo',
                'state' => 'SP',
                'zip_code' => '04571000',
                'ibge_code' => '3550308',
            ],
        ],
        'implantacao' => [
            'name' => 'Lopes e Oliveira Itatinga Ltda',
            'trade_name' => 'São Caetano Materiais para Construção',
            'person_type' => 'pj',
            'document' => '50.355.890/0001-22',
            'phone' => '(14) 3848-9300',
            'email' => null,
            'address' => [
                'street' => 'Rua Benedito Dias de Almeida',
                'number' => '276',
                'neighborhood' => 'Centro',
                'city' => 'Itatinga',
                'state' => 'SP',
                'zip_code' => '18690073',
                'ibge_code' => '3523503',
            ],
        ],
    ];

    public function handle(TenantProvisioningService $provisioning): int
    {
        $only = $this->option('only');

        if ($only !== null && ! array_key_exists($only, self::COMPANIES)) {
            $this->error('Use --only=apresentacao ou --only=implantacao.');

            return self::FAILURE;
        }

        foreach (self::COMPANIES as $tenantId => $company) {
            if ($only !== null && $only !== $tenantId) {
                continue;
            }

            $tenant = $this->provision($provisioning, $tenantId, $company);

            if ($tenant === null) {
                return self::FAILURE;
            }

            $this->enableEverything($tenant, $company);

            if ($tenantId === 'apresentacao') {
                $this->info('Populando a Obra Fácil (pode levar alguns minutos)...');
                (new DemoTenantSeeder)->setContainer($this->laravel)->setCommand($this)->seedInto($tenant);
                $tenant->run(fn () => (new PresentationHistorySeeder)->setContainer($this->laravel)->setCommand($this)->run());
            }

            $domain = $tenant->domains()->value('domain');
            $this->info("✓ {$tenantId} pronto em http://{$domain}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $company
     */
    private function provision(TenantProvisioningService $provisioning, string $tenantId, array $company): ?Tenant
    {
        $existing = Tenant::query()->find($tenantId);

        if ($existing && $this->option('fresh')) {
            $this->warn("Apagando {$tenantId}...");
            $provisioning->delete($existing);
            $existing = null;
        }

        if ($existing) {
            return $existing;
        }

        $this->info("Provisionando {$tenantId}...");

        $previousQueue = config('queue.default');
        config(['queue.default' => 'sync']);

        try {
            $tenant = $provisioning->create(array_merge($company, [
                'id' => $tenantId,
                'admin_email' => 'admin@gestaohub.test',
            ]));
        } finally {
            config(['queue.default' => $previousQueue]);
        }

        $tenant = $tenant->fresh();

        if (! $tenant?->isProvisionReady()) {
            $this->error("Falha ao provisionar {$tenantId}: ".($tenant?->provision_error ?? 'erro desconhecido'));

            return null;
        }

        return $tenant;
    }

    /**
     * @param  array<string, mixed>  $company
     */
    private function enableEverything(Tenant $tenant, array $company): void
    {
        $tenant->run(function () use ($company) {
            $settings = app(TenantSettingService::class);
            $settings->set(CompanyModuleCatalog::COMPANY_MODULES, CompanyModuleCatalog::allModuleKeys());
            $settings->set('company_name', $company['name']);
            app(CompanyOnboardingService::class)->completeOnboarding();
        });
    }
}
