<?php

namespace Database\Seeders\Demo;

use App\Models\AddressType;
use App\Models\ContactType;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\ProductUnit;
use App\Models\SalesChannel;
use Illuminate\Database\Seeder;

class DemoAuxiliaryVolumeSeeder extends Seeder
{
    public function run(DemoConstructionRentalContext $context): void
    {
        foreach (['Comercial', 'Financeiro', 'Obra', 'Emergência', 'Logística'] as $name) {
            ContactType::query()->firstOrCreate(['name' => $name], ['active' => true]);
        }

        foreach (['Comercial', 'Obra', 'Entrega', 'Cobrança', 'Matriz'] as $name) {
            AddressType::query()->firstOrCreate(['name' => $name], ['active' => true]);
        }

        if (! AddressType::query()->where('is_primary', true)->exists()) {
            AddressType::query()->where('name', 'Comercial')->first()?->update(['is_primary' => true]);
        }

        foreach (['Indicação', 'Site', 'Google', 'Feira construção', 'Representante', 'Cliente recorrente'] as $name) {
            PartnerOrigin::query()->firstOrCreate(['name' => $name], ['active' => true]);
        }

        foreach (['Construtora média', 'Construtora grande', 'Pedreiro autônomo', 'Incorporadora', 'Governo', 'VIP'] as $name) {
            PartnerClassification::query()->firstOrCreate(['name' => $name], ['active' => true]);
        }

        foreach (['UN', 'CJ', 'M', 'M2', 'M3', 'HR', 'DIA'] as $code) {
            ProductUnit::query()->firstOrCreate(
                ['code' => $code],
                ['name' => match ($code) {
                    'UN' => 'Unidade',
                    'CJ' => 'Conjunto',
                    'M' => 'Metro',
                    'M2' => 'Metro quadrado',
                    'M3' => 'Metro cúbico',
                    'HR' => 'Hora',
                    'DIA' => 'Diária',
                    default => $code,
                }, 'active' => true],
            );
        }

        foreach (['Loja física', 'Televendas', 'Representante', 'Site', 'Marketplace'] as $name) {
            SalesChannel::query()->firstOrCreate(['name' => $name], ['active' => true]);
        }
    }
}
