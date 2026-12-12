<?php

test('envio tem ação de imprimir romaneio e quantidade humana', function () {
    $index = file_get_contents(resource_path('js/Pages/Operation/Shipments/Index.jsx'));

    expect($index)->toContain("label: 'Imprimir'")
        ->and($index)->toContain('operation.shipments.print')
        ->and($index)->toContain('formatQty')
        ->and($index)->toContain('formatProductLabel');
});

test('retorno formata quantidade e usa picker de locacao', function () {
    $index = file_get_contents(resource_path('js/Pages/Operation/RentalReturns/Index.jsx'));
    $form = file_get_contents(resource_path('js/Pages/Operation/RentalReturns/Partials/RentalReturnCreateForm.jsx'));

    expect($index)->toContain('formatQty')
        ->and($index)->toContain('returnConditionLabels')
        ->and($index)->not->toContain('Nenhum(a)')
        ->and($form)->toContain('value="good"')
        ->and($form)->toContain('RentalReturnSearchPicker')
        ->and($form)->not->toContain('Nenhum(a)');
});

test('label de produto usa SKU com espaço', function () {
    $helper = file_get_contents(resource_path('js/utils/productLabel.js'));
    $relations = file_get_contents(resource_path('js/config/entityRelations.js'));

    expect($helper)->toContain('`${name} (${sku})`')
        ->and($relations)->toContain('formatProductLabel')
        ->and($relations)->not->toContain('`${item.name} [${item.sku}]`');
});

test('ordens de serviço é um item direto do menu de operação', function () {
    $tabs = file_get_contents(resource_path('js/config/routeTabs.js'));
    $menu = substr($tabs, (int) strpos($tabs, "section: 'Operação'"));
    $logistics = strpos($menu, "label: 'Logística'");
    $orders = strpos($menu, "route: 'operation.service-orders.index', label: 'Ordens de serviço'");
    $stock = strpos($menu, "label: 'Estoque'");

    expect($orders)->toBeGreaterThan($logistics)
        ->and($stock)->toBeGreaterThan($orders)
        ->and(substr($menu, $orders, $stock - $orders))->not->toContain('children:');
});

test('reservas estão no menu logística com metadados de aba', function () {
    $tabs = file_get_contents(resource_path('js/config/routeTabs.js'));
    $presentation = file_get_contents(resource_path('js/config/entityPresentation.js'));

    expect($tabs)->toContain("'operation.commitments.index'")
        ->and($tabs)->toContain("label: 'Reservas'")
        ->and($tabs)->toContain("label: 'Logística'")
        ->and($presentation)->toContain("'operation.commitments.index'");
});

test('workspace modal consome flash e legado de search', function () {
    $hook = file_get_contents(resource_path('js/hooks/useWorkspaceModal.js'));

    expect($hook)->toContain('flash?.workspace_modal')
        ->and($hook)->toContain('consumeLegacyWorkspaceQuery')
        ->and($hook)->toContain("router.on('navigate'")
        ->and($hook)->toContain('reloadModalProps')
        ->and($hook)->not->toContain('scrubWorkspaceUrl');
});
