<?php

test('sidebar expoe cockpit e recentes sem bloco operacao do dia', function () {
    $source = file_get_contents(resource_path('js/config/routeTabs.js'));
    $shell = file_get_contents(resource_path('js/Layouts/AppShell.jsx'));

    expect($source)->not->toContain("section: 'Operação do dia'")
        ->and($source)->not->toContain('dayOperationItems')
        ->and($source)->toContain('recentSidebarTabs')
        ->and($shell)->toContain('recentSidebarTabs')
        ->and($shell)->toContain('data-sidebar-section="Recentes"');
});

test('configuracoes expoe atalhos de pagamento contas e fiscal existentes', function () {
    $source = file_get_contents(resource_path('js/config/routeTabs.js'));

    expect($source)->toContain('settingsMenuItems')
        ->and($source)->toContain("route: 'settings.payment-methods.index'")
        ->and($source)->toContain("route: 'settings.financial-accounts.index'")
        ->and($source)->toContain("route: 'fiscal.tax-groups.index'")
        ->and($source)->toContain("label: 'Fiscal'")
        ->and($source)->not->toContain('certificado')
        ->and($source)->not->toContain('certificate');
});

test('tabelas financeiras cabem no sidebar ou tem tooltip com nome completo', function () {
    $source = file_get_contents(resource_path('js/config/routeTabs.js'));
    $shell = file_get_contents(resource_path('js/Layouts/AppShell.jsx'));

    expect($source)->toContain("label: 'Tabelas de preço'")
        ->and($shell)->toContain('itemTitle(item)')
        ->and($shell)->toContain('title={itemTitle(item)}');
});

test('busca rapida fica no rodape do menu, nao no topo', function () {
    $topBar = file_get_contents(resource_path('js/Components/AppTopBar.jsx'));
    $shell = file_get_contents(resource_path('js/Layouts/AppShell.jsx'));
    $trigger = file_get_contents(resource_path('js/Components/CommandPalette/CommandPaletteTrigger.jsx'));
    $hint = file_get_contents(resource_path('js/Components/SidebarShortcutsHint.jsx'));

    expect($topBar)->not->toContain('CommandPaletteTrigger')
        ->and($shell)->toContain('SidebarShortcutsHint')
        ->and($shell)->not->toContain('CommandPaletteTrigger')
        ->and($trigger)->toContain('data-command-palette-trigger="chrome"')
        ->and($hint)->toContain('text-slate-300')
        ->and($hint)->toContain('buscar');
});

test('sidebar abre destinos via openTab e mantem cockpit pinado', function () {
    $shell = file_get_contents(resource_path('js/Layouts/AppShell.jsx'));
    $tabs = file_get_contents(resource_path('js/config/routeTabs.js'));

    expect($shell)->toContain('openTab({')
        ->and($shell)->toContain('data-sidebar-route={item.route}')
        ->and($shell)->toContain('data-sidebar-section={group.section}')
        ->and($shell)->toContain('recentSidebarTabs')
        ->and($tabs)->toContain("'cockpit.index': { title: 'Cockpit'")
        ->and($tabs)->toContain('closable: false');
});
