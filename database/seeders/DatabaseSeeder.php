<?php

namespace Database\Seeders;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Tests\Support\DemoTenantDatabase;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing') && DemoTenantDatabase::hasSeedSnapshot()) {
            DemoTenantDatabase::restoreSeedSnapshot();
            $this->ensureTestingIdentity();
            $tenant = Tenant::query()->find('demo');
            if ($tenant !== null) {
                DemoTenantDatabase::ensurePendingMigrations($tenant);
            }

            return;
        }

        User::query()->updateOrCreate(
            ['email' => 'admin@gestaohub.test'],
            [
                'name' => 'Admin Gestão Hub',
                'password' => 'password',
                'email_verified_at' => now(),
                'is_master' => true,
            ],
        );

        $this->call(CentralFiscalCatalogSeeder::class);
        $this->call(AiModelPricingSeeder::class);
        $this->call(DemoTenantSeeder::class);

        $demo = Tenant::query()->find('demo');

        if ($demo && ! User::query()->where('email', 'operador@gestaohub.test')->exists()) {
            $this->call(DemoOperatorSeeder::class);
        }

        $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
        $operator = User::query()->where('email', 'operador@gestaohub.test')->first();

        if ($admin && $demo) {
            $demo->users()->syncWithoutDetaching([$admin->id]);
        }

        if ($operator && $demo) {
            $demo->users()->syncWithoutDetaching([$operator->id]);
        }

        // Papéis por último: o TenantRolesSeeder percorre os usuários já vinculados ao tenant.
        $this->call(TenantRolesSeeder::class);

        if (app()->environment('testing') && ! DemoTenantDatabase::hasSeedSnapshot()) {
            DemoTenantDatabase::captureSeedSnapshot();
        }
    }

    /**
     * A transação do teste desfaz o banco central. O arquivo do tenant volta do snapshot.
     * Aqui só recolocamos a identidade que o rollback apagou, sem migrar nem reimportar catálogo.
     */
    private function ensureTestingIdentity(): void
    {
        $admin = User::query()->where('email', 'admin@gestaohub.test')->first();
        if (! $admin) {
            $admin = User::query()->create([
                'name' => 'Admin Gestão Hub',
                'email' => 'admin@gestaohub.test',
                'password' => 'password',
                'email_verified_at' => now(),
                'is_master' => true,
            ]);
        }

        $tenant = Tenant::query()->find('demo');
        if (! $tenant && DemoTenantDatabase::exists()) {
            $tenant = Tenant::withoutEvents(fn () => Tenant::query()->create(['id' => 'demo']));
        }

        if (! $tenant) {
            return;
        }

        Domain::query()->firstOrCreate([
            'domain' => 'demo.localhost',
            'tenant_id' => $tenant->id,
        ]);

        $tenant->users()->syncWithoutDetaching([$admin->id]);

        $operator = User::query()->where('email', 'operador@gestaohub.test')->first();

        if (! $operator) {
            $this->call(DemoOperatorSeeder::class);
        } else {
            $tenant->users()->syncWithoutDetaching([$operator->id]);
        }
    }
}
