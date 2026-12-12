<?php

namespace Database\Seeders;

use Database\Seeders\Demo\DemoAuxiliaryVolumeSeeder;
use Database\Seeders\Demo\DemoCatalogVolumeSeeder;
use Database\Seeders\Demo\DemoCommercialVolumeSeeder;
use Database\Seeders\Demo\DemoConstructionRentalContext;
use Database\Seeders\Demo\DemoFieldVolumeSeeder;
use Database\Seeders\Demo\DemoFinancialVolumeSeeder;
use Database\Seeders\Demo\DemoOperationVolumeSeeder;
use Database\Seeders\Demo\DemoOrganizationVolumeSeeder;
use Database\Seeders\Demo\DemoPartnersVolumeSeeder;
use Database\Seeders\Demo\DemoProductLabelSeeder;
use Database\Seeders\Demo\DemoTicketsVolumeSeeder;
use Illuminate\Database\Seeder;

class DemoConstructionRentalSeeder extends Seeder
{
    public function run(): void
    {
        $context = new DemoConstructionRentalContext;

        (new DemoOrganizationVolumeSeeder)->run($context);
        (new DemoAuxiliaryVolumeSeeder)->run($context);
        (new DemoProductLabelSeeder)->run();
        (new DemoPartnersVolumeSeeder)->run($context);
        (new DemoCatalogVolumeSeeder)->run($context);
        (new DemoCommercialVolumeSeeder)->run($context);
        (new DemoOperationVolumeSeeder)->run($context);
        (new DemoFinancialVolumeSeeder)->run($context);
        (new DemoTicketsVolumeSeeder)->run($context);
        (new DemoFieldVolumeSeeder)->run($context);
    }
}
