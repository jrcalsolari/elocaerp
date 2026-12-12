<?php

use Illuminate\Support\Facades\Artisan;

test('mapa RBAC de rotas está sincronizado com heurísticas', function () {
    expect(Artisan::call('permissions:build-route-map', ['--check' => true]))->toBe(0);
});
