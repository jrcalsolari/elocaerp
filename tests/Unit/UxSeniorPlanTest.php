<?php

test('plano de contas usa chartOfAccountTypeLabels sem accountTypes indefinido', function () {
    $source = file_get_contents(resource_path('js/Pages/Settings/ChartOfAccounts/Index.jsx'));

    expect($source)->toContain('labels: chartOfAccountTypeLabels')
        ->and($source)->not->toContain('accountTypes');
});

test('chips de titulos financeiros respeitam direction receivable vs payable', function () {
    $source = file_get_contents(resource_path('js/Pages/Financial/Titles/Partials/FinancialTitleSummaryCards.jsx'));

    expect($source)->toContain("payable: 'Pagos'")
        ->and($source)->toContain("receivable: 'Recebidos'");
});

test('contas a receber usa apenas summary cards como filtro rapido', function () {
    $index = file_get_contents(resource_path('js/Pages/Financial/Titles/Index.jsx'));

    expect($index)->toContain('FinancialTitleSummaryCards')
        ->and($index)->not->toContain('FinancialTitleFilterPresets');
});

test('faturamento usa o painel de indicadores no lugar dos chips', function () {
    $index = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Index.jsx'));

    expect($index)->toContain('logisticsDashboardTop')
        ->and($index)->toContain('asideLayout="grid"')
        ->and($index)->not->toContain('BillingSummaryCards')
        ->and($index)->not->toContain('BillingFilterPresets');
});

test('commercial document form usa modo create essencial e inferencia', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('hideWhenSingleOption')
        ->and($form)->toContain('FormAdvancedSection');
});

test('financial title create form usa modo create essencial', function () {
    $form = file_get_contents(resource_path('js/Pages/Financial/Titles/Partials/FinancialTitleCreateForm.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('FormAdvancedSection')
        ->and($form)->toContain('fixedType');
});

test('service form edit passa id e nao aninha abas no modo avancado', function () {
    $form = file_get_contents(resource_path('js/Pages/Services/Partials/ServiceForm.jsx'));
    $edit = file_get_contents(resource_path('js/Pages/Services/Partials/ServiceEditForm.jsx'));
    $editPage = file_get_contents(resource_path('js/Pages/Services/Edit.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('tabsForShell')
        ->and($form)->toContain('FormAdvancedSection')
        ->and($form)->not->toContain('<ModuleTabsShell tabs={advancedTabs}');
    expect($edit)->toContain('serviceId={service?.id ?? null}');
    expect($editPage)->toContain('serviceId={service?.id ?? null}');
});

test('product form compact create filtra abas e colapsa avancado', function () {
    $form = file_get_contents(resource_path('js/Pages/Products/Partials/ProductForm.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('tabsForShell')
        ->and($form)->toContain('FormAdvancedSection');
});

test('parceiro create usa modo essencial', function () {
    $form = file_get_contents(resource_path('js/Pages/Partners/Partials/PartnerForm.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('tabsForShell')
        ->and($form)->toContain('FormAdvancedSection')
        ->and($form)->toContain('Endereço principal')
        ->and($form)->toContain('Adicionar endereço')
        ->and($form)->not->toContain("visibleTabs.filter((tab) => tab.id === 'dados')");
});

test('locacao create mostra apenas cliente periodo no primeiro paint', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx'));

    expect($form)->toContain('showEssentialCreate')
        ->and($form)->toContain('FormAdvancedSection')
        ->and($form)->toContain('defaultOpen={false}');

    // Modo avançado não marca Tipo/Situação como required (defaults silenciosos).
    preg_match(
        '/showEssentialCreate \? \(\s*<FormAdvancedSection.*?<\/FormAdvancedSection>/s',
        $form,
        $advancedBlock,
    );

    expect($advancedBlock[0] ?? '')
        ->not->toContain('required error={errors.operation_type}')
        ->and($advancedBlock[0] ?? '')->not->toContain('required error={errors.initial_status}');
});

test('tabela de preco create expoe Tipo obrigatorio fora do modo avancado', function () {
    $form = file_get_contents(resource_path('js/Pages/Commercial/PriceTables/Partials/PriceTableForm.jsx'));

    expect($form)->toContain('FormAdvancedSection')
        ->and($form)->toContain('label="Tipo" required');

    preg_match(
        '/<FormAdvancedSection.*?<\/FormAdvancedSection>/s',
        $form,
        $advancedBlock,
    );

    expect($advancedBlock[0] ?? '')
        ->not->toContain('required')
        ->and($advancedBlock[0] ?? '')->toContain('Moeda');
});

test('faturamento desabilita kanban no modo calendario', function () {
    $source = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Index.jsx'));

    expect($source)->toContain("kanbanEnabled={view === 'list'}");
});

test('faturamento abre show do ciclo pelo numero na listagem', function () {
    $source = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Index.jsx'));

    expect($source)->toContain('ListRecordLink onClick={() => openCycleShow(row)}')
        ->and($source)->toContain('onRowClick={(row) => openCycleShow(row)}');
});

test('retorno locacao usa picker tabular e search-rentals', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/RentalReturns/Partials/RentalReturnCreateForm.jsx'));
    $picker = file_get_contents(resource_path('js/Pages/Operation/RentalReturns/Partials/RentalReturnSearchPicker.jsx'));
    $routes = file_get_contents(base_path('routes/web.php'));

    expect($form)->toContain('RentalReturnSearchPicker')
        ->and($form)->toContain('showPicker')
        ->and($form)->toContain('Trocar locação')
        ->and($picker)->toContain('ContextSearchPicker')
        ->and($picker)->toContain('operation.rental-returns.search-rentals')
        ->and($routes)->toContain("->name('rental-returns.search-rentals')");
});

test('devolucao venda reutiliza ContextSearchPicker', function () {
    $picker = file_get_contents(resource_path('js/Pages/Operation/Returns/Partials/SaleSearchPicker.jsx'));

    expect($picker)->toContain('ContextSearchPicker');
});

test('docs 17 documenta padrao picker summary e modo avancado', function () {
    $doc = file_get_contents(base_path('docs/17-guia-implementacao-agentes.md'));

    expect($doc)->toContain('## 16. Padrão Picker → Summary')
        ->and($doc)->toContain('ContextSearchPicker')
        ->and($doc)->toContain('Modo avançado')
        ->and($doc)->toContain('hideWhenSingleOption');
});

test('listagens operacionais expoem summary chips unicos', function () {
    $purchaseQuotes = file_get_contents(resource_path('js/Pages/Operation/PurchaseQuotes/Index.jsx'));
    $shipments = file_get_contents(resource_path('js/Pages/Operation/Shipments/Index.jsx'));
    $fiscal = file_get_contents(resource_path('js/Pages/Fiscal/Documents/Index.jsx'));

    expect($purchaseQuotes)->toContain('logisticsDashboardTop')
        ->and($shipments)->toContain('logisticsDashboardTop')
        ->and($fiscal)->toContain('logisticsDashboardTop')
        ->and($fiscal)->toContain('asideLayout="grid"')
        ->and($fiscal)->not->toContain('CommercialDocumentSummaryChips');
});

test('fiscal document create usa picker antes do formulario', function () {
    $form = file_get_contents(resource_path('js/Pages/Fiscal/Documents/Partials/FiscalDocumentCreateForm.jsx'));

    expect($form)->toContain('showPicker')
        ->and($form)->toContain('Trocar origem')
        ->and($form)->toContain('FormAdvancedSection')
        ->and($form)->toContain('formatMoney(document.total)')
        ->and($form)->not->toContain('toFixed(2)');
});

test('purchase quote create usa modo essencial', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/PurchaseQuotes/Partials/PurchaseQuoteCreateForm.jsx'));

    expect($form)->toContain('useEssentialCreateMode')
        ->and($form)->toContain('FormAdvancedSection')
        ->and($form)->toContain('relationKey="supplierPartner"');
});

test('shipment create oculta filial deposito com inferencia', function () {
    $form = file_get_contents(resource_path('js/Pages/Operation/Shipments/Partials/ShipmentCreateForm.jsx'));

    expect($form)->toContain('hideWhenSingleOption')
        ->and($form)->toContain('FormAdvancedSection');
});

test('form advanced section padroniza copy modo avancado', function () {
    $component = file_get_contents(resource_path('js/Components/Form/FormAdvancedSection.jsx'));

    expect($component)->toContain('Modo avançado')
        ->and($component)->toContain('defaultOpen={false}')
        ->and($component)->toContain('Nunca coloque `required`');
});

test('venda e os usam copy correta no commercial document form', function () {
    $source = file_get_contents(resource_path('js/Pages/Commercial/Partials/CommercialDocumentForm.jsx'));

    expect($source)->toContain('Cliente e itens. Canal, vendedor e validade ficam no modo avançado ou são inferidos.')
        ->and($source)->toContain('a ordem de serviço');
});

test('parceiro por papel oculta chips de papel no formulario', function () {
    $source = file_get_contents(resource_path('js/Pages/Partners/Partials/PartnerForm.jsx'));

    expect($source)->toContain('{!partnerRole && (')
        ->and($source)->toContain('defaultOpen={!showEssentialCreate}');
});

test('cockpit geral prioriza acoes e colapsa graficos', function () {
    $panel = file_get_contents(resource_path('js/Components/Cockpit/CockpitTabPanel.jsx'));

    expect($panel)->toContain('CockpitPriorityStrip')
        ->and($panel)->toContain('Ver gráficos analíticos');
});

test('disponibilidade calendario oferece CTA locar no painel do dia', function () {
    $calendar = file_get_contents(resource_path('js/Pages/Commercial/Availability/Partials/AvailabilityCalendarMonth.jsx'));
    $index = file_get_contents(resource_path('js/Pages/Commercial/Availability/Index.jsx'));

    expect($calendar)->toContain('Locar neste período')
        ->and($index)->toContain('onRentProduct={openRentalForPeriod}');
});

test('disponibilidade calendario alinha chips do painel ao dia selecionado', function () {
    $calendar = file_get_contents(resource_path('js/Pages/Commercial/Availability/Partials/AvailabilityCalendarMonth.jsx'));

    expect($calendar)->toContain('displaySummary')
        ->and($calendar)->toContain("scope: 'day'")
        ->and($calendar)->toContain('Resumo do dia selecionado');
});

test('cockpit abre modal de drilldown no clique e a listagem fica no botão da modal', function () {
    $cockpit = file_get_contents(resource_path('js/Pages/Cockpit/Index.jsx'));
    $modal = file_get_contents(resource_path('js/Components/Cockpit/CockpitDrilldownModal.jsx'));

    expect($cockpit)->toContain('setDrilldownOpen(true)')
        ->and($cockpit)->not->toContain('router.visit')
        ->and($cockpit)->not->toContain('[pageDrilldown]')
        ->and($modal)->toContain('Abrir listagem completa');
});

test('workspace mantem cockpit fixo fora do scroll de abas', function () {
    $tabBar = file_get_contents(resource_path('js/Components/WorkspaceTabBar.jsx'));

    expect($tabBar)->toContain('pinnedTabs')
        ->and($tabBar)->toContain('scrollableTabs')
        ->and($tabBar)->toContain('border-r border-gray-200');
});

test('movimentacoes de estoque abrem painel ao clicar na linha', function () {
    $index = file_get_contents(resource_path('js/Pages/Stock/Movements/Index.jsx'));
    $panel = file_get_contents(resource_path('js/Pages/Stock/Movements/Partials/StockMovementShowPanel.jsx'));

    expect($index)->toContain('onRowClick={openDetail}')
        ->and($index)->toContain('StockMovementShowPanel')
        ->and($panel)->toContain('Ver origem');
});

test('backend expoe reference_link nas movimentacoes', function () {
    $controller = file_get_contents(app_path('Http/Controllers/StockController.php'));

    expect($controller)->toContain('StockMovementReferencePresenter')
        ->and($controller)->toContain('reference_link');
});
