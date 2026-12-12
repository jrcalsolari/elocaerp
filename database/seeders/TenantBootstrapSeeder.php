<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seed mínimo operacional para um tenant recém-criado (sem volume demo).
 */
class TenantBootstrapSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FiscalCatalogSeeder::class);
        $this->call(FiscalSeeder::class);
        $this->call(AssetTypeSeeder::class);
        $this->call(StatusDefinitionSeeder::class);
        $this->call(AutomationAgentDefaultsSeeder::class);
    }
}
