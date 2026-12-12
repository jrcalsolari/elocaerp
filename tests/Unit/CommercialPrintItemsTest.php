<?php

use App\Enums\CommercialDocumentType;
use App\Enums\CommercialItemIntent;
use App\Models\CommercialDocumentItem;
use App\Models\Product;
use App\Services\PrintLayouts\Assemblers\CommercialAssembler;

function mapCommercialPrintItems($items, $type = null): array
{
    $assembler = (new ReflectionClass(CommercialAssembler::class))->newInstanceWithoutConstructor();
    $method = new ReflectionMethod(CommercialAssembler::class, 'mapCommercialItems');

    return $method->invoke($assembler, $items, $type);
}

test('item de locação no orçamento inclui destino na descrição', function () {
    $item = new CommercialDocumentItem([
        'description' => 'Gerador híbrido QA',
        'commercial_intent' => CommercialItemIntent::Rental,
        'quantity' => 1,
        'unit_price' => 350,
        'total' => 350,
    ]);
    $item->setRelation('product', new Product(['name' => 'Gerador', 'sku' => 'G-01', 'unit' => 'UN']));

    $mapped = mapCommercialPrintItems([$item]);

    expect($mapped[0]['descricao'])->toBe('Gerador híbrido QA (Locação)')
        ->and($mapped[0]['destino'])->toBe('Locação');
});

test('item de venda no orçamento não recebe sufixo de locação', function () {
    $item = new CommercialDocumentItem([
        'description' => 'Gerador venda QA',
        'commercial_intent' => CommercialItemIntent::Sale,
        'quantity' => 1,
        'unit_price' => 100,
        'total' => 100,
    ]);
    $item->setRelation('product', new Product(['name' => 'Gerador', 'sku' => 'G-01', 'unit' => 'UN']));

    $mapped = mapCommercialPrintItems([$item]);

    expect($mapped[0]['descricao'])->toBe('Gerador venda QA')
        ->and($mapped[0]['destino'])->toBe('Venda');
});

test('documento de locação indica destino comercial nos itens', function () {
    $item = new CommercialDocumentItem([
        'description' => 'Andaime QA',
        'quantity' => 1,
        'unit_price' => 200,
        'total' => 200,
    ]);
    $item->setRelation('product', new Product(['name' => 'Andaime', 'sku' => 'A-01', 'unit' => 'UN']));

    $mapped = mapCommercialPrintItems([$item], CommercialDocumentType::Rental);

    expect($mapped[0]['descricao'])->toBe('Andaime QA (Locação)')
        ->and($mapped[0]['destino'])->toBe('Locação');
});
