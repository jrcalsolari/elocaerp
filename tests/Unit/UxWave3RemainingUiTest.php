<?php

test('locação coloca itens antes do faturamento e remove copy GestãoClick', function () {
    $source = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx'));

    $itemsPos = strpos($source, 'dataTourSection="itens"');
    $billingPos = strpos($source, 'dataTourSection="financeiro"');

    expect($itemsPos)->toBeInt()
        ->and($billingPos)->toBeInt()
        ->and($itemsPos)->toBeLessThan($billingPos)
        ->and($source)->not->toContain('GestãoClick');
});

test('settings PDV escondem emitir automaticamente stub v1', function () {
    $source = file_get_contents(resource_path('js/Pages/Settings/Pdv/Index.jsx'));

    expect($source)->not->toContain('Emitir automaticamente (stub v1)')
        ->and($source)->not->toContain("value: '2'");
});

test('login limpa erro de obrigatório onChange e sem SSO placeholder', function () {
    $source = file_get_contents(resource_path('js/Pages/Auth/Login.jsx'));

    expect($source)->toContain('clearErrors')
        ->and($source)->toContain('é obrigatório')
        ->and($source)->not->toContain('suggestedTenantUrl')
        ->and($source)->not->toContain('SsoPlaceholderButton')
        ->and($source)->not->toContain('Acesse pelo endereço da sua empresa');
});

test('register e 404 usam marca em pt-BR com link Entrar', function () {
    $register = file_get_contents(resource_path('js/Pages/Auth/Register.jsx'));
    $notFound = file_get_contents(resource_path('js/Pages/Errors/NotFound.jsx'));

    expect($register)->toContain('Cadastro indisponível')
        ->and($register)->toContain('Entrar')
        ->and($register)->not->toContain('Create an account')
        ->and($notFound)->toContain('Página não encontrada')
        ->and($notFound)->toContain('Entrar')
        ->and(file_exists(resource_path('js/Pages/Welcome.jsx')))->toBeFalse();
});

test('estoque lista disponível e reservado', function () {
    $source = file_get_contents(resource_path('js/Pages/Stock/Index.jsx'));

    expect($source)->toContain("label: 'Disponível'")
        ->and($source)->toContain("label: 'Reservado'");
});

test('chamados usam overlay, cancelar e pills SLA clicáveis', function () {
    $source = file_get_contents(resource_path('js/Pages/Operation/Tickets/Index.jsx'));

    expect($source)->toContain('useCancelListPage')
        ->and($source)->toContain("route('operation.tickets.cancel'")
        ->and($source)->toContain('logisticsDashboardTop')
        ->and($source)->toContain('asideLayout="grid"')
        ->and($source)->toContain("label: 'SLA'")
        ->and($source)->toContain("openModal('show', row.id)")
        ->and($source)->not->toContain("router.visit(route('operation.tickets.show'");
});

test('confirm dialog trata Esc Enter e não fecha backdrop destrutivo', function () {
    $source = file_get_contents(resource_path('js/Components/ConfirmDialog.jsx'));

    expect($source)->toContain("event.key === 'Escape'")
        ->and($source)->toContain("event.key !== 'Enter'")
        ->and($source)->toContain("state.variant === 'danger'");
});

test('compra ver financeiro usa contas a pagar', function () {
    $index = file_get_contents(resource_path('js/Pages/Operation/Purchases/Index.jsx'));
    $show = file_get_contents(resource_path('js/Pages/Operation/Purchases/Partials/PurchaseShowPanel.jsx'));

    expect($index)->toContain("route('financial.titles.payable'")
        ->and($index)->not->toContain('financial.payables.index')
        ->and($show)->toContain("route('financial.titles.payable'")
        ->and($show)->not->toContain('financial.payables.index');
});

test('show de locação ativa oferece enviar', function () {
    $source = file_get_contents(resource_path('js/Pages/Commercial/Documents/Partials/RentalShowPanel.jsx'));

    expect($source)->toContain("key: 'ship'")
        ->and($source)->toContain('operationalProgress?.can_ship')
        ->and($source)->toContain("openWorkspaceCreate('operation.shipments.index', rental.id)")
        ->and($source)->toContain('queueWorkspaceModal');
});
