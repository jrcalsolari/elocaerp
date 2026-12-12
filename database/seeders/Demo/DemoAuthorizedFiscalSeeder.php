<?php

namespace Database\Seeders\Demo;

use App\Models\Branch;
use App\Models\Partner;
use Illuminate\Database\Seeder;

class DemoAuthorizedFiscalSeeder extends Seeder
{
    /**
     * Garante 1 NF-e + 1 NFS-e + 1 NFC-e autorizadas (fake/homolog)
     * e mantém NF de compra em rascunho. Sem SEFAZ real.
     */
    public function run(): void
    {
        $context = new DemoConstructionRentalContext;
        $branch = Branch::query()->where('is_main', true)->first()
            ?? Branch::query()->first();

        if (! $branch) {
            return;
        }

        $context->mainBranch = $branch;
        $context->clients = Partner::query()->where('is_client', true)->get();
        $context->suppliers = Partner::query()->where('is_supplier', true)->get();

        (new DemoFinancialVolumeSeeder)->seedFiscalDocuments($context);
    }
}
