<?php

use App\Models\Product;
use App\Models\ProductLabel;
use App\Support\ProductLabels\PaperPresets;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('modelo de etiqueta rejeita nome duplicado', function () {
    ProductLabel::query()->create([
        'name' => 'Etiqueta Única',
        'active' => true,
        'paper_preset' => 'a4_2x5',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $response = $this->post(route('settings.product-labels.store'), [
        'name' => 'Etiqueta Única',
        'paper_preset' => 'a4_2x5',
        'active' => true,
    ]);

    $response->assertSessionHasErrors('name');
});

test('modal studio na listagem carrega props do designer', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Modelo studio',
        'active' => true,
        'paper_preset' => 'a4_2x5',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $this->get(route('settings.product-labels.index', [
        '_modal' => 'studio',
        '_record' => $label->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/ProductLabels/Index')
            ->has('modalProps.label')
            ->where('modalProps.label.id', $label->id)
            ->where('modalProps.label.name', 'Modelo studio')
        );
});

test('usuário autenticado pode listar modelos de etiqueta', function () {
    ProductLabel::query()->create([
        'name' => 'Modelo teste',
        'active' => true,
        'paper_preset' => 'pimaco_6182',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $this->get(route('settings.product-labels.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/ProductLabels/Index')
            ->has('labels.data', 1)
        );
});

test('criar modelo redireciona para o studio', function () {
    $response = $this->post(route('settings.product-labels.store'), [
        'name' => 'Novo modelo',
        'paper_preset' => 'thermal_50x30',
        'active' => true,
    ]);

    $label = ProductLabel::query()->where('name', 'Novo modelo')->first();

    $response->assertRedirect(route('settings.product-labels.index'))
        ->assertSessionHas('workspace_modal', ['type' => 'studio', 'recordId' => $label->id, 'data' => []]);
    expect($label->label_width_mm)->toEqual('50.00');
});

test('studio persiste design com retângulo e imagem', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Layout avançado',
        'active' => true,
        'paper_preset' => 'a4_2x5',
        'design' => ['version' => 1, 'elements' => []],
    ]);

    $design = [
        'version' => 1,
        'elements' => [
            [
                'id' => 'rect-1',
                'type' => 'shape',
                'x' => 1,
                'y' => 1,
                'w' => 40,
                'h' => 10,
                'content' => '',
                'style' => ['shape' => 'rect'],
            ],
            [
                'id' => 'img-1',
                'type' => 'image',
                'x' => 2,
                'y' => 2,
                'w' => 12,
                'h' => 8,
                'content' => '{{produto.imagem}}',
                'style' => ['fit' => 'contain'],
            ],
        ],
    ];

    $this->put(route('settings.product-labels.design.update', $label), ['design' => $design])
        ->assertRedirect()
        ->assertSessionHas('success');

    $saved = $label->fresh()->design;
    expect($saved['elements'])->toHaveCount(2);
    expect($saved['elements'][0]['type'])->toBe('shape');
    expect($saved['elements'][0]['style']['shape'])->toBe('rect');
    expect($saved['elements'][1]['type'])->toBe('image');
    expect($saved['elements'][1]['content'])->toBe('{{produto.imagem}}');
});

test('studio persiste design json', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Layout teste',
        'active' => true,
        'paper_preset' => 'a4_2x5',
        'design' => ['version' => 1, 'elements' => []],
    ]);

    $design = [
        'version' => 1,
        'elements' => [
            [
                'id' => 'el-1',
                'type' => 'text',
                'x' => 2,
                'y' => 2,
                'w' => 40,
                'h' => 6,
                'content' => '{{titulo}}',
                'style' => ['fontSize' => 9, 'fontWeight' => '700', 'align' => 'left', 'color' => '#111'],
            ],
        ],
    ];

    $this->put(route('settings.product-labels.design.update', $label), ['design' => $design])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($label->fresh()->design)->toBe($design);
});

test('preview de etiqueta mantém tokens no conteúdo', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Preview',
        'active' => true,
        'paper_preset' => 'a4_2x5',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $this->get(route('settings.product-labels.preview', $label))
        ->assertOk()
        ->assertSee('Etiquetas')
        ->assertSee('{{titulo}}');
});

test('preview de etiqueta preenche campos do catálogo com produtos reais', function () {
    Product::query()->create([
        'sku' => 'AAA-PREVIEW',
        'name' => 'AAA Andaime de prévia',
        'sale_price' => 99.9,
        'is_service' => false,
    ]);
    $label = ProductLabel::query()->create([
        'name' => 'Preview catálogo',
        'active' => true,
        'paper_preset' => 'thermal_50x30',
        'design' => ['version' => 1, 'elements' => [
            ['id' => 'nome', 'type' => 'text', 'x' => 2, 'y' => 2, 'w' => 40, 'h' => 6, 'content' => '{{produto.nome}}', 'style' => []],
            ['id' => 'preco', 'type' => 'text', 'x' => 2, 'y' => 10, 'w' => 40, 'h' => 6, 'content' => 'R$ {{produto.preco}}', 'style' => []],
        ]],
    ]);

    $this->get(route('settings.product-labels.preview', $label))
        ->assertOk()
        ->assertSee('AAA Andaime de prévia')
        ->assertSee('R$ 99,90')
        ->assertDontSee('R$ R$')
        ->assertDontSee('{{produto.nome}}');
});

test('preview de etiqueta gera pdf com setasign fpdf', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Preview PDF',
        'active' => true,
        'paper_preset' => 'a4_2x5',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $response = $this->get(route('settings.product-labels.preview', $label).'?format=pdf');

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
});

test('impressão mantém tokens até mapeamento futuro', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Print',
        'active' => true,
        'paper_preset' => 'thermal_50x30',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $product = Product::query()->catalogProducts()->first()
        ?? Product::query()->create([
            'sku' => 'LBL-TEST',
            'name' => 'Produto Etiqueta',
            'sale_price' => 12.5,
            'is_service' => false,
        ]);

    $url = route('products.labels.print', [
        'product_label_id' => $label->id,
        'product_ids' => $product->id,
        'skip_cells' => 0,
        "qty_{$product->id}" => 2,
    ]);

    $this->get($url)
        ->assertOk()
        ->assertSee('{{titulo}}')
        ->assertDontSee($product->name);
});

test('impressão exige modelo ativo', function () {
    $label = ProductLabel::query()->create([
        'name' => 'Inativo',
        'active' => false,
        'paper_preset' => 'a4_2x5',
        'design' => PaperPresets::defaultDesign(),
    ]);

    $product = Product::query()->catalogProducts()->first();

    $this->get(route('products.labels.print', [
        'product_label_id' => $label->id,
        'product_ids' => $product->id,
    ]))->assertNotFound();
});
