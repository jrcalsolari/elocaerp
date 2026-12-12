<?php

use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;
use App\Support\Authorization\SystemRoles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

function actingAsTenantUser(?User $user = null): User
{
    $user ??= User::query()->where('email', 'admin@gestaohub.test')->first()
        ?? User::factory()->create();

    if (! tenancy()->initialized) {
        $tenant = Tenant::query()->find('demo');

        if ($tenant) {
            tenancy()->initialize($tenant);
        }
    }

    $tenant = tenant();
    if ($tenant && ! $user->canAccessTenant($tenant)) {
        $tenant->users()->syncWithoutDetaching([$user->id]);
    }

    if ($tenant) {
        app(TenantMemberSyncService::class)->upsertForTenant($tenant->getKey(), $user);

        $member = TenantMember::query()->find($user->getKey());
        $defaultRole = $user->isMaster() ? SystemRoles::SUPER : SystemRoles::ADMIN;

        if ($member && ! $member->roles()->exists()) {
            $user->assignRole($defaultRole);
        }
    }

    test()->actingAs($user);

    return $user;
}

/**
 * Reutiliza o agente de catálogo do tenant (seed) em vez de duplicar catalog_key.
 *
 * @param  array<string, mixed>  $attributes
 */
function catalogAgentForTest(string $catalogKey, array $attributes = []): Agent
{
    $defaults = [
        'name' => 'Teste '.$catalogKey,
        'catalog_key' => $catalogKey,
        'instructions' => 'test',
        'autonomy' => AgentAutonomy::Observe,
        'enabled' => true,
    ];

    $agent = Agent::query()->firstWhere('catalog_key', $catalogKey);

    if ($agent === null) {
        return Agent::query()->create(array_merge($defaults, $attributes));
    }

    $agent->fill(array_merge($defaults, $attributes));
    $agent->save();

    return $agent->fresh() ?? $agent;
}

function withTenant(callable $callback): mixed
{
    $tenant = Tenant::query()->find('demo');

    if (! $tenant) {
        test()->seed(DatabaseSeeder::class);
        $tenant = Tenant::query()->find('demo');
    }

    if (! $tenant) {
        throw new RuntimeException('Tenant demo não encontrado. Execute DatabaseSeeder.');
    }

    tenancy()->initialize($tenant);

    try {
        return $callback();
    } finally {
        tenancy()->end();
    }
}

function e2eCaptureCentralPdo(): void
{
    test()->e2eCentralPdo = DB::connection('sqlite')->getPdo();
}

function e2eRestoreCentralPdo(): void
{
    if (tenancy()->initialized) {
        tenancy()->end();
    }

    $pdo = test()->e2eCentralPdo ?? null;

    if (! $pdo instanceof PDO) {
        return;
    }

    DB::connection('sqlite')->setPdo($pdo);
    DB::connection('sqlite')->setReadPdo($pdo);
    DB::connection('central')->setPdo($pdo);
    DB::connection('central')->setReadPdo($pdo);
}
