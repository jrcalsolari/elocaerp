<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoOperatorSeeder extends Seeder
{
    /**
     * Usuário operator no banco central, vinculado ao tenant demo.
     * Idempotente: não duplica e não altera o master.
     * Papéis são atribuídos pelo TenantRolesSeeder (escopo tenant).
     */
    public function run(?Tenant $tenant = null): void
    {
        $tenant ??= Tenant::query()->find('demo');

        if (! $tenant) {
            return;
        }

        $operator = User::query()->updateOrCreate(
            ['email' => 'operador@gestaohub.test'],
            [
                'name' => 'Operador Gestão Hub',
                'password' => 'password',
                'email_verified_at' => now(),
                'is_master' => false,
            ],
        );

        $tenant->users()->syncWithoutDetaching([$operator->id]);
    }
}
