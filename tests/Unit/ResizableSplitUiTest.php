<?php

it('a tabela das listagens com painel pode ser redimensionada e maximizada', function () {
    $page = file_get_contents(resource_path('js/Components/ModuleListPage.jsx'));
    $split = file_get_contents(resource_path('js/Components/ResizableSplit.jsx'));
    $stock = file_get_contents(resource_path('js/Pages/Stock/Partials/StockPositionLayout.jsx'));
    $billing = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Index.jsx'));
    $shipments = file_get_contents(resource_path('js/Pages/Operation/Shipments/Index.jsx'));
    $dre = file_get_contents(resource_path('js/Pages/Financial/Dre/Index.jsx'));
    $titles = file_get_contents(resource_path('js/Pages/Financial/Titles/Index.jsx'));
    $settlements = file_get_contents(resource_path('js/Pages/Financial/Settlements/Index.jsx'));
    $cashFlow = file_get_contents(resource_path('js/Pages/Financial/CashFlow/Index.jsx'));

    expect($page)->toContain('ResizableSplit')
        ->and($page)->toContain('tableMaximized')
        ->and($split)->toContain('Maximizar tabela')
        ->and($split)->toContain('Restaurar painel')
        ->and($split)->toContain('Redimensionar tabela')
        ->and($stock)->toContain('ResizableSplit')
        ->and($billing)->toContain('ResizableSplit')
        ->and($shipments)->toContain('asideLayout="grid"')
        ->and($dre)->toContain('ResizableSplit')
        ->and($dre)->toContain('storageKey="financial-dre"')
        ->and($titles)->toContain('asideLayout="grid"')
        ->and($settlements)->toContain('ResizableSplit')
        ->and($cashFlow)->toContain('storageKey="financial-cash-flow"');
});
