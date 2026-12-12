<?php

use App\Console\Commands\BuildRoutePermissionMapCommand;

it('gera route_permissions.php em array curto compatível com Pint', function () {
    $contents = BuildRoutePermissionMapCommand::formatMapContents([
        'field.visits.index' => 'field.visits.view',
        'field.visits.transition' => 'field.visits.transition',
    ]);

    expect($contents)
        ->toContain('return [')
        ->not->toContain('return array (')
        ->toContain("'field.visits.index' => 'field.visits.view',")
        ->toContain('// Gerado por permissions:build-route-map');
});
