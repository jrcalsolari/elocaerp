<?php

test('create comercial não vira aba no routeTabMeta', function () {
    $tabs = file_get_contents(resource_path('js/config/routeTabs.js'));
    $presentation = file_get_contents(resource_path('js/config/routePresentation.js'));
    $workspace = file_get_contents(resource_path('js/contexts/WorkspaceTabsContext.jsx'));

    expect($tabs)->not->toContain("'commercial.quotations.create'")
        ->and($tabs)->not->toContain("'commercial.rentals.create'")
        ->and($tabs)->not->toContain("'operation.sales.create'")
        ->and($presentation)->toContain('MODAL_ROUTE_PATTERN')
        ->and($presentation)->toContain('isFormModalRoute')
        ->and($presentation)->toContain("'commercial.quotations.create'")
        ->and($presentation)->toContain("'commercial.rentals.create'")
        ->and($workspace)->toContain('if (isFormModalRoute(routeName))');
});

test('calendário de disponibilidade anuncia dias com aria-label', function () {
    $source = file_get_contents(resource_path('js/Pages/Commercial/Availability/Partials/AvailabilityCalendarMonth.jsx'));

    expect($source)->toContain('formatDayAccessibleName')
        ->and($source)->toContain('aria-label={formatDayAccessibleName(date, counts, { isToday })}')
        ->and($source)->toContain('aria-hidden="true"')
        ->and($source)->toContain('sem indicadores de disponibilidade')
        ->and($source)->toContain("parts.join(', ')");
});

test('listagens comerciais escondem vendedor e canal vazios via util compartilhado', function () {
    $utils = file_get_contents(resource_path('js/utils/listColumns.js'));
    $quotations = file_get_contents(resource_path('js/Pages/Commercial/Quotations/Index.jsx'));
    $rentals = file_get_contents(resource_path('js/Pages/Commercial/Rentals/Index.jsx'));
    $sales = file_get_contents(resource_path('js/Pages/Operation/Sales/Index.jsx'));
    $module = file_get_contents(resource_path('js/Components/ModuleListPage.jsx'));

    expect($utils)->toContain("autoHideEmptyKeys = new Set(['salesperson', 'sales_channel'])")
        ->and($utils)->toContain('export function hideEmptyColumns')
        ->and($module)->toContain('hideEmptyColumns(columns, listRows)')
        ->and($quotations)->toContain('salespersonListName')
        ->and($rentals)->toContain('salespersonListName')
        ->and($sales)->toContain('commercialPipelineColumns')
        ->and(file_get_contents(resource_path('js/config/commercialDocumentListColumns.jsx')))->toContain('salespersonListName')
        ->and($quotations)->toContain('logisticsDashboardTop')
        ->and($rentals)->toContain('logisticsDashboardTop')
        ->and($sales)->toContain('logisticsDashboardTop');
});

test('listagens comerciais usam ListSummaryChips com situações reais do catálogo', function () {
    $chips = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentSummaryChips.jsx'));
    $purchases = file_get_contents(resource_path('js/Pages/Operation/Purchases/Index.jsx'));
    $orders = file_get_contents(resource_path('js/Pages/Operation/ServiceOrders/Index.jsx'));
    $quotations = file_get_contents(resource_path('js/Pages/Commercial/Quotations/Index.jsx'));
    $rentals = file_get_contents(resource_path('js/Pages/Commercial/Rentals/Index.jsx'));
    $sales = file_get_contents(resource_path('js/Pages/Operation/Sales/Index.jsx'));

    expect($chips)->toContain("from '@/Components/ListSummaryChips'")
        ->and($chips)->toContain('useStatusCatalog')
        ->and($chips)->toContain('entityType')
        ->and($chips)->not->toContain("label: 'Rascunho'")
        ->and($quotations)->toContain('logisticsDashboardTop')
        ->and($quotations)->toContain('asideLayout="grid"')
        ->and($rentals)->toContain('logisticsDashboardTop')
        ->and($rentals)->toContain('asideLayout="grid"')
        ->and($sales)->toContain('logisticsDashboardTop')
        ->and($sales)->toContain('asideLayout="grid"')
        ->and($purchases)->toContain('logisticsDashboardTop')
        ->and($purchases)->toContain('asideLayout="grid"')
        ->and($orders)->toContain('logisticsDashboardTop')
        ->and($orders)->toContain('asideLayout="grid"');
});
