<?php

use App\Authorization\PermissionCatalog;

it('inclui no catálogo todas as permissões do mapa de rotas', function () {
    $missing = PermissionCatalog::routePermissionsMissingFromCatalog();

    expect($missing)->toBeEmpty(
        'Permissões ausentes do catálogo (Perfis): '.implode(', ', $missing),
    );
});

it('expõe módulos alinhados ao menu para gestão de perfis', function () {
    $modules = PermissionCatalog::modules();
    $keys = collect($modules)->pluck('key')->all();

    expect($keys)->toContain('inicio', 'cadastros', 'comercial', 'operacao', 'financeiro', 'configuracoes', 'plataforma');
});
