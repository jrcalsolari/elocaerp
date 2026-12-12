<?php

use App\Models\User;
use App\Services\Auth\SanctumTokenService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('perfil api tokens exige autenticação', function () {
    $this->get(route('profile.api-tokens.index'))
        ->assertRedirect(route('login'));
});

test('tokens da api exigem confirmação de senha', function () {
    actingAsTenantUser();

    $this->get(route('profile.api-tokens.index'))
        ->assertRedirect(route('password.confirm'));
});

test('usuário pode criar e revogar token no perfil', function () {
    $user = actingAsTenantUser();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('profile.api-tokens.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Profile/ApiTokens'));

    $response = $this->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('profile.api-tokens.store'), ['name' => 'Integração teste']);

    $response->assertRedirect(route('profile.api-tokens.index'));
    $plainToken = $response->getSession()->get('newApiToken');

    expect($user->sanctumTokens()->count())->toBe(1);
    expect($plainToken)->not->toBeNull();

    $tokenId = $user->sanctumTokens()->first()->id;

    actingAsTenantUser($user);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->withHeader('Authorization', 'Bearer '.$plainToken)
        ->getJson('/api/v1/partners')
        ->assertOk();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('profile.api-tokens.destroy', $tokenId))
        ->assertRedirect(route('profile.api-tokens.index'));

    expect($user->sanctumTokens()->count())->toBe(0);
});

test('usuário não pode revogar token de outro usuário', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $issued = app(SanctumTokenService::class)->issue($owner, 'token-owner');

    actingAsTenantUser($other);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('profile.api-tokens.destroy', $issued->accessToken->id))
        ->assertNotFound();

    expect($owner->sanctumTokens()->count())->toBe(1);
});
