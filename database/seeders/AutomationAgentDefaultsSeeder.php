<?php

namespace Database\Seeders;

use App\Services\Automation\AgentCatalogInstaller;
use Illuminate\Database\Seeder;

class AutomationAgentDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        app(AgentCatalogInstaller::class)->installMissing();
    }
}
