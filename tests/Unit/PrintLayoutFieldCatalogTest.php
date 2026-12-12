<?php

use App\Enums\PrintDocumentType;
use App\Services\CustomField\CustomFieldService;
use App\Support\PrintLayouts\PrintLayoutFieldCatalog;

test('fatura expoe placeholders financeiros e nao comerciais extras', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::Invoice);

    expect($keys)->toContain('titulo.valor')
        ->and($keys)->toContain('titulo.tipo')
        ->and($keys)->toContain('titulo.saldo')
        ->and($keys)->toContain('titulo.parcela_label')
        ->and($keys)->toContain('parceiro.cidade')
        ->and($keys)->toContain('empresa.documento')
        ->and($keys)->not->toContain('vendedor.nome')
        ->and($keys)->not->toContain('fiscal.chave')
        ->and($keys)->not->toContain('documento.validade')
        ->and($keys)->not->toContain('totais.frete')
        ->and(count(PrintLayoutFieldCatalog::forType(PrintDocumentType::Invoice)))->toBeGreaterThan(50);
});

test('recibo expoe baixas e campos de recibo', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::Receipt);
    $tables = PrintLayoutFieldCatalog::tableSourcesForType(PrintDocumentType::Receipt);

    expect($keys)->toContain('recibo.total_recebido')
        ->and($keys)->toContain('titulo.descricao')
        ->and(collect($tables)->pluck('key')->all())->toBe(['settlements']);
});

test('fiscal expoe placeholders fiscais e tabela fiscal', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::Fiscal);
    $tables = PrintLayoutFieldCatalog::tableSourcesForType(PrintDocumentType::Fiscal);

    expect($keys)->toContain('fiscal.chave')
        ->and($keys)->toContain('totais.impostos')
        ->and($keys)->not->toContain('titulo.valor')
        ->and(collect($tables)->pluck('key')->all())->toBe(['fiscal_items']);
});

test('orcamento expoe placeholders comerciais', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::Quotation);
    $tables = PrintLayoutFieldCatalog::tableSourcesForType(PrintDocumentType::Quotation);

    expect($keys)->toContain('vendedor.nome')
        ->and($keys)->toContain('vendedor.email')
        ->and($keys)->toContain('documento.validade')
        ->and($keys)->toContain('documento.deposito')
        ->and($keys)->toContain('totais.frete')
        ->and($keys)->not->toContain('titulo.valor')
        ->and($keys)->not->toContain('fiscal.chave')
        ->and($keys)->not->toContain('documento.pedido_compra')
        ->and($keys)->not->toContain('documento.inicio')
        ->and($keys)->not->toContain('documento.empenho')
        ->and(collect($tables)->pluck('key')->all())->toBe(['items'])
        ->and(count(PrintLayoutFieldCatalog::forType(PrintDocumentType::Quotation)))->toBeGreaterThan(50);
});

test('proposta nao expoe campos de compra locacao nem financeiro', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::Proposal);

    expect($keys)->toContain('documento.validade')
        ->and($keys)->toContain('vendedor.nome')
        ->and($keys)->toContain('totais.subtotal')
        ->and($keys)->not->toContain('documento.pedido_compra')
        ->and($keys)->not->toContain('documento.empenho')
        ->and($keys)->not->toContain('documento.processo_publico')
        ->and($keys)->not->toContain('documento.inicio')
        ->and($keys)->not->toContain('documento.fim')
        ->and($keys)->not->toContain('titulo.valor')
        ->and($keys)->not->toContain('contrato.clausulas');
});

test('locacao expoe periodo e nao validade de oferta', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::Rental);

    expect($keys)->toContain('documento.inicio')
        ->and($keys)->toContain('documento.fim')
        ->and($keys)->toContain('documento.pedido_compra')
        ->and($keys)->toContain('documento.empenho')
        ->and($keys)->not->toContain('documento.validade');
});

test('pedido de compra nao expoe vendedor nem canal de venda', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::PurchaseOrder);
    $groups = collect(PrintLayoutFieldCatalog::forType(PrintDocumentType::PurchaseOrder))->pluck('group')->unique()->all();

    expect($keys)->toContain('documento.numero')
        ->and($keys)->not->toContain('vendedor.nome')
        ->and($keys)->not->toContain('documento.canal')
        ->and($keys)->not->toContain('documento.deposito')
        ->and($keys)->not->toContain('documento.validade')
        ->and($keys)->not->toContain('documento.pedido_compra')
        ->and($groups)->toContain('Fornecedor')
        ->and($groups)->not->toContain('Parceiro');
});

test('ordem de servico nao expoe periodo nem vendedor de venda', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::ServiceOrder);

    expect($keys)->toContain('documento.numero')
        ->and($keys)->toContain('totais.total')
        ->and($keys)->toContain('os.prioridade')
        ->and($keys)->toContain('os.entrada')
        ->and($keys)->toContain('os.equipamentos')
        ->and($keys)->not->toContain('totais.frete')
        ->and($keys)->not->toContain('documento.inicio')
        ->and($keys)->not->toContain('vendedor.nome')
        ->and($keys)->not->toContain('documento.pedido_compra')
        ->and($keys)->not->toContain('documento.validade');
});

test('venda expoe pedido do cliente e compra publica', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::Sale);

    expect($keys)->toContain('documento.pedido_compra')
        ->and($keys)->toContain('documento.empenho')
        ->and($keys)->toContain('vendedor.nome')
        ->and($keys)->not->toContain('documento.validade')
        ->and($keys)->not->toContain('documento.inicio')
        ->and($keys)->not->toContain('contrato.clausulas');
});

test('boleto expoe tabela de titulos', function () {
    $catalog = PrintLayoutFieldCatalog::tableCatalogForType(PrintDocumentType::Boleto);

    expect(array_keys($catalog))->toBe(['titles'])
        ->and($catalog['titles'])->not->toBeEmpty();
});

test('contrato inclui clausulas alem dos campos comerciais', function () {
    $keys = PrintLayoutFieldCatalog::allowedKeys(PrintDocumentType::Contract);

    expect($keys)->toContain('contrato.clausulas')
        ->and($keys)->toContain('vendedor.nome')
        ->and($keys)->toContain('documento.inicio')
        ->and($keys)->toContain('documento.empenho')
        ->and($keys)->not->toContain('documento.pedido_compra')
        ->and($keys)->not->toContain('documento.validade');
});

test('catalogo cobre todos os tipos sem misturar dominios', function () {
    $cases = [
        PrintDocumentType::Invoice->value => [
            'has' => ['titulo.valor', 'parceiro.nome'],
            'missing' => ['vendedor.nome', 'documento.pedido_compra', 'fiscal.chave', 'contrato.clausulas'],
            'tables' => ['items'],
        ],
        PrintDocumentType::Receipt->value => [
            'has' => ['recibo.total_recebido'],
            'missing' => ['vendedor.nome', 'documento.pedido_compra', 'fiscal.chave'],
            'tables' => ['settlements'],
        ],
        PrintDocumentType::Fiscal->value => [
            'has' => ['fiscal.chave'],
            'missing' => ['titulo.valor', 'vendedor.nome', 'documento.pedido_compra'],
            'tables' => ['fiscal_items'],
        ],
        PrintDocumentType::Boleto->value => [
            'has' => ['boleto.linha', 'titulo.valor'],
            'missing' => ['vendedor.nome', 'documento.pedido_compra', 'fiscal.chave'],
            'tables' => ['titles'],
        ],
        PrintDocumentType::Carne->value => [
            'has' => ['boleto.quantidade'],
            'missing' => ['vendedor.nome', 'documento.validade'],
            'tables' => ['titles'],
        ],
        PrintDocumentType::Quotation->value => [
            'has' => ['documento.validade', 'vendedor.nome', 'totais.frete'],
            'missing' => ['documento.pedido_compra', 'documento.empenho', 'documento.inicio', 'titulo.valor'],
            'tables' => ['items'],
        ],
        PrintDocumentType::Proposal->value => [
            'has' => ['documento.validade', 'vendedor.nome'],
            'missing' => ['documento.pedido_compra', 'documento.empenho', 'documento.inicio', 'contrato.clausulas'],
            'tables' => ['items'],
        ],
        PrintDocumentType::Rental->value => [
            'has' => ['documento.inicio', 'documento.pedido_compra', 'documento.empenho'],
            'missing' => ['documento.validade', 'titulo.valor', 'contrato.clausulas'],
            'tables' => ['items'],
        ],
        PrintDocumentType::Sale->value => [
            'has' => ['documento.pedido_compra', 'documento.empenho', 'vendedor.nome'],
            'missing' => ['documento.validade', 'documento.inicio', 'contrato.clausulas'],
            'tables' => ['items'],
        ],
        PrintDocumentType::PurchaseOrder->value => [
            'has' => ['documento.numero', 'totais.total'],
            'missing' => ['vendedor.nome', 'documento.canal', 'documento.pedido_compra', 'documento.validade'],
            'tables' => ['items'],
        ],
        PrintDocumentType::ServiceOrder->value => [
            'has' => ['documento.numero', 'totais.total', 'os.prioridade', 'os.entrada'],
            'missing' => ['vendedor.nome', 'documento.inicio', 'documento.pedido_compra', 'documento.validade', 'totais.frete'],
            'tables' => ['items'],
        ],
        PrintDocumentType::Contract->value => [
            'has' => ['contrato.clausulas', 'documento.inicio', 'documento.empenho'],
            'missing' => ['documento.pedido_compra', 'documento.validade', 'titulo.valor'],
            'tables' => ['items'],
        ],
        PrintDocumentType::PdvReceipt->value => [
            'has' => ['pdv.caixa', 'pdv.operador', 'pdv.rodape', 'pdv.nao_fiscal'],
            'missing' => ['titulo.valor', 'recibo.total_recebido', 'vendedor.nome', 'documento.pedido_compra'],
            'tables' => ['items', 'pagamentos'],
        ],
        PrintDocumentType::Shipment->value => [
            'has' => ['locacao.numero', 'documento.deposito', 'documento.previsto', 'transportadora.nome'],
            'missing' => ['titulo.valor', 'vendedor.nome', 'documento.pedido_compra', 'totais.total', 'contrato.clausulas'],
            'tables' => ['items'],
        ],
    ];

    foreach (PrintDocumentType::cases() as $type) {
        expect($cases)->toHaveKey($type->value);
        $expectation = $cases[$type->value];
        $keys = PrintLayoutFieldCatalog::allowedKeys($type);
        $tables = collect(PrintLayoutFieldCatalog::tableSourcesForType($type))->pluck('key')->all();

        foreach ($expectation['has'] as $key) {
            expect($keys)->toContain($key);
        }
        foreach ($expectation['missing'] as $key) {
            expect($keys)->not->toContain($key);
        }
        expect($tables)->toBe($expectation['tables']);
    }
});

test('tabela de itens comerciais expoe destino', function () {
    $fields = collect(PrintLayoutFieldCatalog::tableFields('items'))->pluck('key')->all();

    expect($fields)->toContain('descricao')
        ->and($fields)->toContain('destino');
});

test('customFieldsForType aceita proposta sem usar enum como chave de array', function () {
    $service = Mockery::mock(CustomFieldService::class);
    $service->shouldReceive('getDefinitions')->andReturn(collect());

    $fields = PrintLayoutFieldCatalog::customFieldsForType(PrintDocumentType::Proposal, $service);

    expect($fields)->toBeArray();
});
