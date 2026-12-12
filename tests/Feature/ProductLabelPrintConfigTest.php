<?php

use App\Enums\EntityType;
use App\Models\Asset;
use App\Models\CustomFieldDefinition;
use App\Models\Product;
use App\Models\ProductLabel;
use App\Models\ProductLabelPrintConfig;
use App\Services\ProductLabels\ProductLabelPlaceholderResolver;
use App\Support\ProductLabels\PaperPresets;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('usuário pode salvar configuração de impressão com mapeamento', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Modelo mapeado',
        'active' => true,
        'paper_preset' => 'a4_2x5',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $response = $this->post(route('settings.product-label-print-configs.store'), [
        'name' => 'Prateleira produto',
        'product_label_id' => $label->id,
        'source_type' => 'product',
        'placeholder_mappings' => [
            '{{titulo}}' => 'produto.nome',
            '{{codigo}}' => 'produto.gtin',
            '{{preco}}' => 'produto.preco',
        ],
    ]);

    $response->assertRedirect()->assertSessionHas('success');

    $config = ProductLabelPrintConfig::query()->where('name', 'Prateleira produto')->first();
    expect($config)->not->toBeNull();
    expect($config->placeholder_mappings['{{titulo}}'])->toBe('produto.nome');
});

test('impressão com configuração salva substitui placeholders mapeados', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Print mapeado',
        'active' => true,
        'paper_preset' => 'thermal_50x30',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $config = ProductLabelPrintConfig::query()->create([
        'name' => 'Config produto',
        'product_label_id' => $label->id,
        'source_type' => 'product',
        'placeholder_mappings' => [
            '{{titulo}}' => 'produto.nome',
            '{{codigo}}' => 'produto.sku',
            '{{preco}}' => 'produto.preco',
        ],
        'active' => true,
    ]);

    $product = Product::query()->create([
        'sku' => 'MAP-'.uniqid(),
        'name' => 'Produto Mapeado',
        'sale_price' => 99.9,
        'is_service' => false,
    ]);

    $url = route('products.labels.print', [
        'print_config_id' => $config->id,
        'product_ids' => $product->id,
        "qty_{$product->id}" => 1,
    ]);

    $this->get($url)
        ->assertOk()
        ->assertSee($product->name)
        ->assertSee($product->sku)
        ->assertSee('R$ 99,90');
});

test('impressão de bem usa placeholders mapeados', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Print bem',
        'active' => true,
        'paper_preset' => 'thermal_50x30',
        'design' => [
            'version' => 1,
            'elements' => [
                [
                    'id' => 't1',
                    'type' => 'text',
                    'x' => 2,
                    'y' => 2,
                    'w' => 40,
                    'h' => 6,
                    'content' => '{{serial}} / {{patrimonio}}',
                    'style' => ['fontSize' => 9],
                ],
            ],
        ],
    ]);

    $product = Product::query()->catalogProducts()->first()
        ?? Product::query()->create([
            'sku' => 'SER-001',
            'name' => 'Equipamento',
            'is_service' => false,
            'control_mode' => 'serialized',
        ]);

    $asset = Asset::query()->create([
        'product_id' => $product->id,
        'serial_number' => 'SN-12345',
        'asset_tag' => 'PAT-999',
        'status' => 'available',
    ]);

    $url = route('products.labels.print', [
        'product_label_id' => $label->id,
        'source_type' => 'asset',
        'asset_ids' => $asset->id,
        'mappings' => [
            '{{serial}}' => 'bem.serial',
            '{{patrimonio}}' => 'bem.patrimonio',
        ],
    ]);

    $this->get($url)
        ->assertOk()
        ->assertSee('SN-12345')
        ->assertSee('PAT-999');
});

test('impressão resolve campo customizado de produto', function () {
    CustomFieldDefinition::query()->create([
        'entity_type' => EntityType::Product,
        'key' => 'voltagem',
        'label' => 'Voltagem',
        'type' => 'text',
        'active' => true,
        'sort_order' => 1,
    ]);

    $label = ProductLabel::query()->create([
        'name' => 'Custom field print',
        'active' => true,
        'paper_preset' => 'thermal_50x30',
        'design' => [
            'version' => 1,
            'elements' => [
                [
                    'id' => 't1',
                    'type' => 'text',
                    'x' => 2,
                    'y' => 2,
                    'w' => 40,
                    'h' => 6,
                    'content' => '{{voltagem}}',
                    'style' => ['fontSize' => 9],
                ],
            ],
        ],
    ]);

    $product = Product::query()->create([
        'sku' => 'CF-'.uniqid(),
        'name' => 'Produto CF',
        'is_service' => false,
        'custom_fields' => ['voltagem' => '220V'],
    ]);

    $url = route('products.labels.print', [
        'product_label_id' => $label->id,
        'source_type' => 'product',
        'product_ids' => $product->id,
        'mappings' => [
            '{{voltagem}}' => 'produto.custom.voltagem',
        ],
    ]);

    $this->get($url)
        ->assertOk()
        ->assertSee('220V');
});

test('impressão resolve campo customizado de bem', function () {
    CustomFieldDefinition::query()->create([
        'entity_type' => EntityType::Asset,
        'key' => 'horimetro',
        'label' => 'Horímetro',
        'type' => 'number',
        'active' => true,
        'sort_order' => 1,
    ]);

    $label = ProductLabel::query()->create([
        'name' => 'Custom asset print',
        'active' => true,
        'paper_preset' => 'thermal_50x30',
        'design' => [
            'version' => 1,
            'elements' => [
                [
                    'id' => 't1',
                    'type' => 'text',
                    'x' => 2,
                    'y' => 2,
                    'w' => 40,
                    'h' => 6,
                    'content' => '{{horas}}',
                    'style' => ['fontSize' => 9],
                ],
            ],
        ],
    ]);

    $product = Product::query()->create([
        'sku' => 'SER-'.uniqid(),
        'name' => 'Equipamento CF',
        'is_service' => false,
        'control_mode' => 'serialized',
    ]);

    $asset = Asset::query()->create([
        'product_id' => $product->id,
        'serial_number' => 'SN-CF-01',
        'asset_tag' => 'PAT-CF-01',
        'status' => 'available',
        'custom_fields' => ['horimetro' => '1542'],
    ]);

    $url = route('products.labels.print', [
        'product_label_id' => $label->id,
        'source_type' => 'asset',
        'asset_ids' => $asset->id,
        'mappings' => [
            '{{horas}}' => 'bem.custom.horimetro',
        ],
    ]);

    $this->get($url)
        ->assertOk()
        ->assertSee('1542');
});

test('resolver extrai tokens e monta mapa em runtime', function () {
    $resolver = new ProductLabelPlaceholderResolver;

    $tokens = $resolver->extractTokensFromDesign([
        'elements' => [
            ['content' => '{{titulo}}'],
            ['content' => 'Cód: {{codigo}}'],
        ],
    ]);

    expect($tokens)->toBe(['{{titulo}}', '{{codigo}}']);

    $product = new Product([
        'name' => 'Furadeira',
        'sku' => 'FUR-01',
        'gtin' => '7890000000001',
        'sale_price' => 150,
    ]);

    $map = $resolver->buildRuntimeMap([
        '{{titulo}}' => 'produto.nome',
        '{{codigo}}' => 'produto.sku',
    ], $product);

    expect($resolver->resolve('{{titulo}} — {{codigo}}', $map))->toBe('Furadeira — FUR-01');
});
