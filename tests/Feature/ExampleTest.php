<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

/**
 * Na raiz de um host de empresa (subdomínio do tenant) a aplicação leva ao
 * login ou ao cockpit. A raiz do domínio central é o site institucional
 * (ver tests/Feature/Site/SiteHomeTest.php).
 */
const TENANT_HOST = 'http://demo.localhost';

test('home redirects guests to login', function () {
    $this->seed(DatabaseSeeder::class);
    auth()->guard('web')->forgetUser();
    $this->flushSession();

    $this->get(TENANT_HOST.'/')
        ->assertRedirect(TENANT_HOST.'/login');
});

test('home redirects authenticated users to dashboard', function () {
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();

    $this->actingAs($user)
        ->get(TENANT_HOST.'/')
        ->assertRedirect(TENANT_HOST.'/dashboard');
});
