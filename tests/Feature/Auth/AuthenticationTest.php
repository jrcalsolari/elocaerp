<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\InitializeDemoTenant;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('/images/branding/favicon.png', false);
        $response->assertSee('/images/branding/apple-touch-icon.png', false);
        $response->assertDontSee('gestao-hub-logo.png', false);
        $response->assertInertia(fn ($page) => $page
            ->component('Auth/Login')
            ->missing('suggestedTenantUrl')
        );
    }

    public function test_central_domain_login_returns_clickable_tenant_url(): void
    {
        $user = User::factory()->create();

        Tenant::withoutEvents(function () use ($user) {
            $tenant = Tenant::query()->find('demo') ?? Tenant::query()->create([
                'id' => 'demo',
                'name' => 'Demo',
                'person_type' => 'pj',
                'document' => '11222333000181',
                'document_digits' => '11222333000181',
                'phone' => '11999999999',
                'address' => [
                    'street' => 'Rua A',
                    'number' => '1',
                    'neighborhood' => 'Centro',
                    'city' => 'São Paulo',
                    'state' => 'SP',
                    'zip_code' => '01001000',
                ],
            ]);
            Domain::query()->firstOrCreate(['domain' => 'demo.localhost', 'tenant_id' => $tenant->id]);
            $tenant->users()->attach($user->id);
        });

        tenancy()->end();

        $response = $this->withoutMiddleware(InitializeDemoTenant::class)
            ->from('/login')
            ->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ]);

        $response->assertSessionHasErrors(['email', 'tenant_url']);
        $this->assertStringContainsString(
            'Acesse pelo endereço da sua empresa',
            session('errors')->first('email'),
        );
        $this->assertStringContainsString('demo.localhost', session('errors')->first('tenant_url'));
        $this->assertGuest();
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::factory()->create();
        Tenant::query()->find('demo')?->users()->attach($user->id);

        $response = $this->withHeaders(['HOST' => 'demo.localhost'])->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->withServerVariables(['HTTP_HOST' => 'demo.localhost'])->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }
}
