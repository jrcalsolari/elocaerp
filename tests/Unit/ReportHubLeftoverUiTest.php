<?php

use App\Reports\ReportCatalog;

test('hub de relatórios usa um CTA Abrir por card', function () {
    $hub = file_get_contents(resource_path('js/Pages/Platform/ReportHub/Partials/ReportHubTabContent.jsx'));

    expect($hub)->toContain('ReportCatalogCard')
        ->and($hub)->toContain('onOpen=')
        ->and($hub)->not->toContain('ListRecordLink')
        ->and($hub)->not->toContain('onRowClick')
        ->and($hub)->toContain('Análises');
});

test('rótulos do menu de relatórios estão em pt-BR', function () {
    $tabs = file_get_contents(resource_path('js/config/routeTabs.js'));

    expect($tabs)->toContain("label: 'Hub Relatórios'")
        ->and($tabs)->toContain("title: 'Hub Relatórios'")
        ->and($tabs)->toContain("title: 'DRE'")
        ->and($tabs)->toContain("label: 'DRE'")
        ->and($tabs)->not->toContain("title: 'Relatórios financeiros'")
        ->and($tabs)->not->toContain("label: 'Hub de relatórios'");
});

test('dre é tela própria e não abre o hub de relatórios', function () {
    $controller = file_get_contents(app_path('Http/Controllers/Financial/ReportController.php'));
    $catalog = file_get_contents(app_path('Reports/ReportCatalog.php'));

    expect($controller)->toContain("Inertia::render('Financial/Dre/Index'")
        ->and($controller)->toContain('platform.report-hub.index')
        ->and($catalog)->not->toContain('financeiro.dre')
        ->and(file_exists(resource_path('js/Pages/Financial/Dre/Index.jsx')))->toBeTrue();
});

test('catálogo de logs usa rótulo em pt-BR', function () {
    expect(ReportCatalog::find('logs.sistema')->label)->toBe('Auditoria do sistema');
});
