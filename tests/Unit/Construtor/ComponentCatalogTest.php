<?php

use App\Construtor\Catalog\ComponentCatalog;

it('component catalog includes preferred kit and full inventory', function () {
    $prompt = ComponentCatalog::toPrompt();
    $scan = ComponentCatalog::scan();

    expect($prompt)
        ->toContain('Kit preferido')
        ->toContain('Inventário completo')
        ->toContain('@/Components/DataTable')
        ->toContain('@/Components/Form/SearchSelect')
        ->toContain('shell');

    expect($scan)->not->toBeEmpty();

    $imports = collect($scan)->pluck('import')->all();

    expect($imports)
        ->toContain('@/Components/DataTable')
        ->toContain('@/Components/AppTopBar')
        ->toContain('@/Components/Form/SearchSelect');
});

it('preferred names include core construtor kit', function () {
    expect(ComponentCatalog::preferredNames())
        ->toContain('DataTable')
        ->toContain('Metric')
        ->toContain('Chart')
        ->toContain('SearchSelect')
        ->toContain('CompactFormModal')
        ->toContain('TableRowActions')
        ->toContain('ShowDetailField');

    expect(ComponentCatalog::toPrompt())
        ->toContain('formatDateTime')
        ->toContain('[{ id, name }]');
});
