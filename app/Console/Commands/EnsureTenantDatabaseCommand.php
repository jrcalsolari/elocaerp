<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Stancl\Tenancy\Contracts\TenantWithDatabase;

class EnsureTenantDatabaseCommand extends Command
{
    protected $signature = 'tenants:ensure-database {tenant=demo : ID do tenant}';

    protected $description = 'Cria o banco MySQL do tenant quando o registro central existe mas o database foi apagado';

    public function handle(): int
    {
        /** @var TenantWithDatabase|null $tenant */
        $tenant = Tenant::query()->find($this->argument('tenant'));

        if (! $tenant) {
            $this->error('Tenant não encontrado.');

            return self::FAILURE;
        }

        $manager = $tenant->database()->manager();
        $database = $tenant->database()->getName();

        if ($manager->databaseExists($database)) {
            $this->info("Database [{$database}] já existe.");

            return self::SUCCESS;
        }

        if (! $manager->createDatabase($tenant)) {
            $this->error("Falha ao criar database [{$database}].");

            return self::FAILURE;
        }

        $this->info("Database [{$database}] criado.");

        return self::SUCCESS;
    }
}
