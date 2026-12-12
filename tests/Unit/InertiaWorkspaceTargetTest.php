<?php

use App\Http\Controllers\InertiaWorkspaceController;

test('rotas de listagem index são alvo válido de workspace', function () {
    $controller = new InertiaWorkspaceController;
    $method = new ReflectionMethod($controller, 'isWorkspaceTarget');

    expect($method->invoke($controller, 'partners.clients.index'))->toBeTrue()
        ->and($method->invoke($controller, 'products.index'))->toBeTrue();
});

test('rotas de mutação não são alvo de workspace', function () {
    $controller = new InertiaWorkspaceController;
    $method = new ReflectionMethod($controller, 'isWorkspaceTarget');

    expect($method->invoke($controller, 'partners.clients.store'))->toBeFalse()
        ->and($method->invoke($controller, 'partners.clients.update'))->toBeFalse();
});
