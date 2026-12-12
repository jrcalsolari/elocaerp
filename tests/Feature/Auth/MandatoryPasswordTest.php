<?php

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    config(['tenancy.database.prefix' => 'plt011w']);
    $this->seed(DatabaseSeeder::class);
});

test('usuario com must_change_password e redirecionado para troca', function () {
    $user = actingAsTenantUser();
    $user->forceFill(['must_change_password' => true])->save();

    $this->withoutVite();
    $response = $this->get(route('dashboard'));

    $response->assertRedirect(route('mandatory-password.edit'));
});

test('troca de senha obrigatoria remove flag', function () {
    $user = actingAsTenantUser();
    $user->forceFill(['must_change_password' => true])->save();

    $response = $this->post(route('mandatory-password.update'), [
        'password' => 'NovaSenhaSegura1!',
        'password_confirmation' => 'NovaSenhaSegura1!',
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();
    expect($user->fresh()->must_change_password)->toBeFalse();
});
