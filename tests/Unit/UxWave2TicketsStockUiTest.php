<?php

test('overlay do chamado usa verbos de acao e confirmacao sem redesenho', function () {
    $source = file_get_contents(resource_path('js/Pages/Operation/Tickets/Partials/TicketShowPanel.jsx'));

    expect($source)->toContain('useConfirm')
        ->and($source)->toContain('Iniciar atendimento')
        ->and($source)->toContain('Aguardando cliente')
        ->and($source)->toContain('Cancelar chamado')
        ->and($source)->toContain('Gerar ordem de serviço')
        ->and($source)->toContain("route('operation.tickets.transition'")
        ->and($source)->toContain("route('operation.tickets.convert-service-order'")
        ->and($source)->toContain('transitionLabel')
        ->and($source)->toContain('irreversibleTransitions')
        ->and($source)->not->toContain('window.confirm');
});

test('ajuste de estoque usa tipo entrada saida e quantidade absoluta', function () {
    $form = file_get_contents(resource_path('js/Pages/Stock/Partials/StockAdjustForm.jsx'));
    $index = file_get_contents(resource_path('js/Pages/Stock/Index.jsx'));

    expect($form)->toContain('useConfirm')
        ->and($form)->toContain('Entrada')
        ->and($form)->toContain('Saída')
        ->and($form)->toContain('Ajustar estoque:')
        ->and($form)->toContain('Selecione um produto.')
        ->and($form)->toContain('Selecione um depósito.')
        ->and($form)->toContain('Informe uma quantidade positiva.')
        ->and($form)->toContain('form.setError(errors)')
        ->and($form)->toContain('min="0"')
        ->and($form)->toContain('direction')
        ->and($form)->toContain('Motivo')
        ->and($form)->not->toContain('Positivo para entrada')
        ->and($form)->not->toContain('products[0]')
        ->and($form)->not->toContain('warehouses[0]')
        ->and($form)->not->toContain('window.confirm')
        ->and($index)->toContain('openAdjust')
        ->and($index)->toContain('adjustContext');
});
