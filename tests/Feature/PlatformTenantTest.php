<?php

use App\Enums\TenantProvisionStatus;
use App\Http\Middleware\InitializeDemoTenant;
use App\Jobs\Tenancy\ProvisionTenantJob;
use App\Models\Branch;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Organization\CompanyOnboardingService;
use App\Services\Organization\TenantSettingService;
use App\Support\Onboarding\CompanyModuleCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('master pode criar tenant com dados completos', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();
    $tenantId = 'acme-'.strtolower(substr(md5((string) microtime(true)), 0, 6));

    $response = $this->actingAs($master)->post(route('platform.tenants.store'), [
        'id' => $tenantId,
        'name' => 'ACME Locações Ltda',
        'trade_name' => 'ACME',
        'person_type' => 'pj',
        'document' => '11222333000181',
        'phone' => '11999998888',
        'email' => 'contato@acme.test',
        'address' => [
            'street' => 'Rua Teste',
            'number' => '100',
            'neighborhood' => 'Centro',
            'city' => 'São Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
        ],
        'admin_name' => 'Admin ACME',
        'admin_email' => 'admin@acme.test',
        'admin_password' => 'Password123',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $tenant = Tenant::query()->find($tenantId);
    expect($tenant)->not->toBeNull();
    expect($tenant->document_digits)->toBe('11222333000181');
    expect($tenant->provision_status)->toBe(TenantProvisionStatus::Ready);
    expect($tenant->provision_progress)->toBe(100);

    $domain = Domain::query()->where('tenant_id', $tenantId)->first();
    expect($domain?->domain)->toBe("{$tenantId}.localhost");

    $admin = User::query()->where('email', 'admin@acme.test')->first();
    expect($admin)->not->toBeNull();
    expect($admin->email_verified_at)->not->toBeNull();
    expect($admin->tenants()->where('tenants.id', $tenantId)->exists())->toBeTrue();

    tenancy()->initialize($tenant);
    setPermissionsTeamId($tenantId);
    expect($admin->hasRole('admin'))->toBeTrue();
    expect(app(CompanyOnboardingService::class)->isOnboardingPending())->toBeTrue();
    expect(app(CompanyOnboardingService::class)->enabledModules())->toBe([]);
    expect(Branch::query()->where('is_main', true)->exists())->toBeFalse();
    expect(app(TenantSettingService::class)->get(CompanyModuleCatalog::ONBOARDING_STATUS))
        ->toBe(CompanyModuleCatalog::STATUS_PENDING);
    expect(app(TenantSettingService::class)->timezone())->toBe(TenantSettingService::DEFAULT_TIMEZONE);
    tenancy()->end();
});

test('criação de tenant despacha job e deixa o cadastro pendente até o provisionamento', function () {
    Bus::fake([ProvisionTenantJob::class]);

    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();
    $tenantId = 'job-'.strtolower(substr(md5((string) microtime(true)), 0, 6));

    $this->actingAs($master)->post(route('platform.tenants.store'), [
        'id' => $tenantId,
        'name' => 'Job Locações Ltda',
        'trade_name' => 'JobCo',
        'person_type' => 'pj',
        'document' => '45723174000110',
        'phone' => '11999998888',
        'email' => 'contato@jobco.test',
        'address' => [
            'street' => 'Rua Teste',
            'number' => '100',
            'neighborhood' => 'Centro',
            'city' => 'São Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
        ],
        'admin_name' => 'Admin Job',
        'admin_email' => 'admin@jobco.test',
        'admin_password' => 'Password123',
    ])->assertRedirect()->assertSessionHas('success');

    Bus::assertDispatched(
        ProvisionTenantJob::class,
        fn (ProvisionTenantJob $job) => $job->tenantId === $tenantId,
    );

    $tenant = Tenant::query()->find($tenantId);
    expect($tenant)->not->toBeNull();
    expect($tenant->provision_status)->toBe(TenantProvisionStatus::Pending);
    expect($tenant->provision_progress)->toBe(0);
    expect($tenant->provision_step)->toBe('queued');
});

test('criação de tenant rejeita CPF/CNPJ duplicado', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();

    $response = $this->actingAs($master)->post(route('platform.tenants.store'), [
        'id' => 'outra',
        'name' => 'Outra Empresa',
        'person_type' => 'pj',
        'document' => '52567322000119',
        'phone' => '11988887777',
        'address' => [
            'street' => 'Rua B',
            'number' => '2',
            'neighborhood' => 'Centro',
            'city' => 'São Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
        ],
        'admin_name' => 'Admin',
        'admin_email' => 'admin2@gestaohub.test',
        'admin_password' => 'Password123',
    ]);

    $response->assertSessionHasErrors('document');
});

test('master pode atualizar tenant existente', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();
    $tenantId = 'update-'.strtolower(substr(md5((string) microtime(true)), 0, 6));

    $this->actingAs($master)->post(route('platform.tenants.store'), [
        'id' => $tenantId,
        'name' => 'Empresa Update Ltda',
        'trade_name' => 'Update',
        'person_type' => 'pj',
        'document' => '19131243000197',
        'phone' => '11999998888',
        'email' => 'contato@update.test',
        'address' => [
            'street' => 'Rua Teste',
            'number' => '100',
            'neighborhood' => 'Centro',
            'city' => 'São Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
        ],
        'admin_name' => 'Admin Update',
        'admin_email' => 'admin@update.test',
        'admin_password' => 'Password123',
    ])->assertRedirect()->assertSessionHasNoErrors();

    // A matriz nasce no onboarding da empresa; simula o onboarding concluído para validar a sincronização.
    Tenant::query()->findOrFail($tenantId)->run(fn () => Branch::query()->create([
        'name' => 'Matriz',
        'trade_name' => 'Update',
        'is_main' => true,
        'active' => true,
    ]));

    $response = $this->actingAs($master)->put(route('platform.tenants.update', $tenantId), [
        'name' => 'Empresa Update Alterada',
        'trade_name' => 'Update Alterada',
        'person_type' => 'pj',
        'document' => '19131243000197',
        'phone' => '11988887777',
        'email' => 'novo@update.test',
        'address' => [
            'street' => 'Rua Atualizada',
            'number' => '200',
            'neighborhood' => 'Centro',
            'city' => 'São Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
        ],
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $tenant = Tenant::query()->findOrFail($tenantId);
    expect($tenant->name)->toBe('Empresa Update Alterada');
    expect($tenant->email)->toBe('novo@update.test');

    tenancy()->initialize($tenant);
    $branch = Branch::query()->where('is_main', true)->first();
    expect($branch?->trade_name)->toBe('Update Alterada');
    expect($branch?->email)->toBe('novo@update.test');
    tenancy()->end();
});

test('master acessa listagem de empresas com overlays e copy serializado', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();
    $demo = Tenant::query()->findOrFail('demo');

    $this->actingAs($master)
        ->get(route('platform.tenants.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Platform/Tenants/Index')
            ->has('tenants.data')
            ->has('personTypeOptions')
            ->has('tqlSchema')
            ->has('fieldLabels')
            ->has('tenants.data.0.id')
            ->has('tenants.data.0.name')
            ->has('tenants.data.0.person_type_label')
            ->has('tenants.data.0.domain')
            ->has('tenants.data.0.provision_status')
            ->has('tenants.data.0.provision_progress')
        );

    $this->actingAs($master)
        ->get(route('platform.tenants.index', ['_modal' => 'create']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.record', null)
            ->has('modalProps.personTypeOptions')
        );

    $this->actingAs($master)
        ->get(route('platform.tenants.index', ['_modal' => 'edit', '_record' => 'demo']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.record.id', 'demo')
            ->where('modalProps.record.name', $demo->name)
            ->where('modalProps.record.domain', 'demo.localhost')
        );

    expect(Route::has('platform.tenants.destroy'))->toBeTrue();
});

test('busca de empresas encontra pelo nome sem afetar o tenant demo', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();
    $demo = Tenant::query()->findOrFail('demo');

    $this->actingAs($master)
        ->get(route('platform.tenants.index', ['search' => $demo->name]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tenants.data.0.id', 'demo')
            ->where('tenants.total', 1)
        );

    $this->actingAs($master)
        ->get(route('platform.tenants.index', ['search' => 'empresa-inexistente-xyz']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('tenants.total', 0));

    expect(Tenant::query()->find('demo'))->not->toBeNull();
});

test('master pode excluir tenant e o banco correspondente', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();
    $tenantId = 'del-'.strtolower(substr(md5((string) microtime(true)), 0, 6));

    $tenant = Tenant::withoutEvents(function () use ($tenantId) {
        return Tenant::query()->create([
            'id' => $tenantId,
            'name' => 'Empresa Delete',
            'person_type' => 'pj',
            'document' => '33000167000101',
            'document_digits' => '33000167000101',
            'phone' => '11999998888',
            'address' => [
                'street' => 'Rua Teste',
                'number' => '100',
                'neighborhood' => 'Centro',
                'city' => 'São Paulo',
                'state' => 'SP',
                'zip_code' => '01001000',
            ],
        ]);
    });
    Domain::query()->create(['domain' => "{$tenantId}.localhost", 'tenant_id' => $tenantId]);

    $manager = $tenant->database()->manager();
    $databaseName = $tenant->database()->getName();
    $manager->createDatabase($tenant);

    expect($manager->databaseExists($databaseName))->toBeTrue();

    $response = $this->actingAs($master)->delete(route('platform.tenants.destroy', $tenantId));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    expect(Tenant::query()->find($tenantId))->toBeNull();
    expect(Domain::query()->where('tenant_id', $tenantId)->exists())->toBeFalse();
    expect($manager->databaseExists($databaseName))->toBeFalse();
    expect(Tenant::query()->find('demo'))->not->toBeNull();
});

test('usuário comum não exclui tenant', function () {
    $user = User::factory()->create(['is_master' => false]);
    Tenant::query()->find('demo')?->users()->attach($user->id);

    $this->actingAs($user)
        ->delete(route('platform.tenants.destroy', 'demo'))
        ->assertForbidden();

    expect(Tenant::query()->find('demo'))->not->toBeNull();
});

test('usuário comum não acessa tela de tenants', function () {
    $user = User::factory()->create(['is_master' => false]);
    Tenant::query()->find('demo')?->users()->attach($user->id);

    $this->actingAs($user)
        ->get(route('platform.tenants.index'))
        ->assertForbidden();
});

test('master faz login em qualquer tenant identificado', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();

    $response = $this->withHeaders(['HOST' => 'demo.localhost'])->post('/login', [
        'email' => $master->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($master);
});

test('usuário comum não faz login em tenant sem vínculo', function () {
    Tenant::withoutEvents(function () {
        $tenant = Tenant::query()->create([
            'id' => 'isolado',
            'name' => 'Isolado',
            'person_type' => 'pj',
            'document' => '33444555000166',
            'document_digits' => '33444555000166',
            'phone' => '11977776666',
            'address' => [
                'street' => 'Rua C',
                'number' => '3',
                'neighborhood' => 'Centro',
                'city' => 'São Paulo',
                'state' => 'SP',
                'zip_code' => '01001000',
            ],
        ]);
        Domain::query()->create(['domain' => 'isolado.localhost', 'tenant_id' => $tenant->id]);
    });

    $user = User::factory()->create(['is_master' => false]);
    Tenant::query()->find('demo')?->users()->attach($user->id);

    tenancy()->end();

    $response = $this->withoutMiddleware(InitializeDemoTenant::class)
        ->from('/login')
        ->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('usuário comum faz login no tenant vinculado', function () {
    $user = User::factory()->create(['is_master' => false]);
    Tenant::query()->find('demo')?->users()->attach($user->id);

    $response = $this->withHeaders(['HOST' => 'demo.localhost'])->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);
});

test('usuário comum não faz login no domínio central', function () {
    $user = User::factory()->create(['is_master' => false]);
    Tenant::query()->find('demo')?->users()->attach($user->id);

    tenancy()->end();

    $response = $this->withoutMiddleware(InitializeDemoTenant::class)
        ->from('/login')
        ->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('usuário pode pertencer a múltiplos tenants', function () {
    $user = User::factory()->create(['is_master' => false]);
    Tenant::query()->find('demo')?->users()->attach($user->id);

    $other = Tenant::withoutEvents(function () {
        $tenant = Tenant::query()->create([
            'id' => 'beta',
            'name' => 'Beta',
            'person_type' => 'pf',
            'document' => '52998224705',
            'document_digits' => '52998224705',
            'phone' => '11966665555',
            'address' => [
                'street' => 'Rua D',
                'number' => '4',
                'neighborhood' => 'Centro',
                'city' => 'São Paulo',
                'state' => 'SP',
                'zip_code' => '01001000',
            ],
        ]);
        Domain::query()->create(['domain' => 'beta.localhost', 'tenant_id' => $tenant->id]);

        return $tenant;
    });
    $other->users()->attach($user->id);

    expect($user->canAccessTenant('demo'))->toBeTrue();
    expect($user->canAccessTenant('beta'))->toBeTrue();
});
