<?php

test('documentos fiscais pedem confirmação e não usam window.prompt', function () {
    $source = file_get_contents(resource_path('js/Pages/Fiscal/Documents/Index.jsx'));

    expect($source)->toContain('TableRowActionsMenu')
        ->and($source)->not->toContain('window.prompt')
        ->and($source)->not->toContain('window.confirm');
});

test('faturamento pede confirmação antes de processar e faturar', function () {
    $index = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Index.jsx'));
    $show = file_get_contents(resource_path('js/Pages/Fiscal/Billing/Partials/BillingCycleShowPanel.jsx'));

    expect($index)->toContain('useConfirm')
        ->and($index)->toContain('Processar faturamento?')
        ->and($index)->not->toContain('window.confirm')
        ->and($show)->toContain('useConfirm')
        ->and($show)->toContain('Faturar ciclo?');
});

test('baixa em lote reutiliza overlay de revisão e não post imediato', function () {
    $index = file_get_contents(resource_path('js/Pages/Financial/Titles/Index.jsx'));
    $form = file_get_contents(resource_path('js/Pages/Financial/Settlements/Partials/SettlementForm.jsx'));

    expect($index)->toContain("openModal('settle-bulk'")
        ->and($index)->not->toContain("route('financial.settlements.bulk-store')")
        ->and($form)->toContain('financial.settlements.bulk-store')
        ->and($form)->toContain('bulkTitles')
        ->and($form)->toContain("onChange={(e) => form.setData('amount', e.target.value)}");
});

test('settings gerais fiscais escondem emitir automaticamente stub v1', function () {
    $source = file_get_contents(resource_path('js/Pages/Settings/General/Index.jsx'));

    expect($source)->not->toContain('Emitir automaticamente (stub v1)')
        ->and($source)->not->toContain("value: '2'");
});

test('edit de titulo financeiro usa CurrencyInput e nao spinbutton number', function () {
    $source = file_get_contents(resource_path('js/Pages/Financial/Titles/Partials/FinancialTitleEditForm.jsx'));

    expect($source)->toContain("import CurrencyInput from '@/Components/Form/CurrencyInput'")
        ->and($source)->toContain('<CurrencyInput')
        ->and($source)->toContain('id="amount"')
        ->and($source)->toContain('id="interest_amount"')
        ->and($source)->toContain('id="discount_amount"')
        ->and($source)->not->toContain('type="number"');
});

test('copy financeiro usa descriptor de titulo e forma de baixa Selecione', function () {
    $index = file_get_contents(resource_path('js/Pages/Financial/Titles/Index.jsx'));
    $display = file_get_contents(resource_path('js/utils/financialTitleDisplay.js'));
    $settlement = file_get_contents(resource_path('js/Pages/Financial/Settlements/Partials/SettlementForm.jsx'));
    $formClasses = file_get_contents(resource_path('js/config/formClasses.js'));

    expect($index)->toContain('financialTitleDescriptor')
        ->and($index)->toContain('financialTitleKindLabel')
        ->and($index)->toContain('Novo título')
        ->and($index)->not->toContain('Novo conta')
        ->and($display)->toContain('GENERIC_NUMBER_COPY')
        ->and($display)->toContain("'Título'")
        ->and($display)->not->toMatch('/return [\'"]T[\'"]/')
        ->and($settlement)->toContain('emptyLabel="Selecione"')
        ->and($settlement)->toContain('financialTitleDescriptor')
        ->and($formClasses)->toContain("SELECT_EMPTY_REQUIRED = 'Selecione'");
});

test('header tem sino realtime sem axios e preserva hamburger e FlashToast', function () {
    $bell = file_get_contents(resource_path('js/Components/NotificationBell.jsx'));
    $shell = file_get_contents(resource_path('js/Layouts/AppShell.jsx'));
    $topBar = file_get_contents(resource_path('js/Components/AppTopBar.jsx'));
    $app = file_get_contents(resource_path('js/app.jsx'));

    expect($bell)->toContain('useTenantChannel')
        ->and($bell)->toContain('notifications.${userId}')
        ->and($bell)->toContain('.notification.created')
        ->and($bell)->not->toContain('axios')
        ->and($shell)->toContain('<NotificationBell')
        ->and($shell)->toContain('fa-bars')
        ->and($topBar)->toContain('<NotificationBell')
        ->and($app)->toContain('FlashToast');
});

test('dropdown de abas do cockpit nao duplica Geral', function () {
    $nav = file_get_contents(resource_path('js/Components/Cockpit/CockpitTabNav.jsx'));
    $helper = file_get_contents(resource_path('js/utils/cockpitTabOverflow.js'));

    expect($nav)->toContain('overflowDropdownTabs')
        ->and($helper)->toContain('tab.id !== firstId')
        ->and($helper)->toContain('hiddenTabIds.includes(tab.id)');
});
