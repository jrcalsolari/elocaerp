<?php

use App\Ai\Agents\ProductLabelCopilotAgent;
use App\Ai\Catalog\ProductLabelAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Tools\Cockpit\ListScreenAgentsTool;
use App\Ai\Tools\ProductLabels\CreateProductLabelTool;
use App\Ai\Tools\ProductLabels\GetProductLabelSchemaTool;
use App\Ai\Tools\ProductLabels\GetProductLabelTool;
use App\Ai\Tools\ProductLabels\QueryProductLabelsTool;
use App\Ai\Tools\ProductLabels\UpdateProductLabelDesignTool;
use App\Ai\Tools\ProductLabels\UpdateProductLabelTool;
use App\Models\ProductLabel;
use App\Services\Ai\AiPendingApprovalService;
use App\Services\ProductLabels\ProductLabelService;
use App\Support\ProductLabels\PaperPresets;
use App\Support\ProductLabels\ProductLabelDesignMutator;
use App\Support\ProductLabels\ProductLabelDesignPreview;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('schema de etiqueta inclui presets e tipos de elemento', function () {
    $payload = app(ProductLabelAgentSchema::class)->build();

    expect($payload['presets'])->toBeArray()
        ->and(collect($payload['presets'])->pluck('key'))->toContain('thermal_50x30', 'custom')
        ->and($payload['design']['element_types'])->toContain('text', 'barcode', 'qr');
});

test('ListScreenAgentsTool inclui agente de etiquetas', function () {
    $tool = app(ListScreenAgentsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect(collect($payload['agents'])->pluck('key'))->toContain('partners', 'product-labels');
});

test('contexto de etiquetas usa chave isolada', function () {
    $list = AiAssistantContext::fromArray(['route' => 'settings.product-labels.index']);
    $studio = AiAssistantContext::fromArray(['product_label_id' => '11111111-1111-1111-1111-111111111111']);

    expect($list->contextKey())->toBe('product_labels')
        ->and($list->isProductLabelContext())->toBeTrue()
        ->and($studio->contextKey())->toBe('product_labels.11111111-1111-1111-1111-111111111111');
});

test('GetProductLabelSchemaTool devolve catálogo operacional', function () {
    $tool = new GetProductLabelSchemaTool(app(ProductLabelAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKeys(['modelo', 'presets', 'design', 'placeholders', 'grade'])
        ->and($payload['grade']['exemplo_duas_colunas_5x3_5_sem_folha']['page_width_mm'])->toBe(100)
        ->and($payload['grade']['exemplo_usuario_pediu_a4']['page_width_mm'])->toBe(210);
});

test('instruções do agente separam folha pedida de folha calculada pela grade', function () {
    $text = (string) (new ProductLabelCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'settings.product-labels.index']),
    ))->instructions();

    expect($text)->toContain('INFORMOU o tamanho da folha')
        ->and($text)->toContain('use EXATAMENTE')
        ->and($text)->toContain('folha 100×35')
        ->and($text)->not->toContain('Nunca térmica 1 coluna nem page 100×35');
});

test('QueryProductLabelsTool lista modelos existentes', function () {
    ProductLabel::query()->create([
        'name' => 'Termica IA',
        'active' => true,
        'paper_preset' => 'thermal_50x30',
        'design' => PaperPresets::defaultDesign(),
        ...PaperPresets::get('thermal_50x30'),
    ]);

    $payload = json_decode((string) (new QueryProductLabelsTool)->handle(new Request(['search' => 'Termica'])), true);

    expect($payload['count'])->toBeGreaterThanOrEqual(1)
        ->and(collect($payload['labels'])->pluck('name'))->toContain('Termica IA');
});

test('CreateProductLabelTool persiste a folha informada no tamanho da grade', function () {
    $tool = new CreateProductLabelTool(app(ProductLabelService::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'name' => 'Duas colunas 50x35 IA',
        'paper_preset' => 'custom',
        'label_width_mm' => 50,
        'label_height_mm' => 35,
        'columns' => 2,
        'rows' => 1,
        'page_width_mm' => 100,
        'page_height_mm' => 35,
        'gap_x_mm' => 0,
        'gap_y_mm' => 0,
        'margin_top_mm' => 0,
        'margin_right_mm' => 0,
        'margin_bottom_mm' => 0,
        'margin_left_mm' => 0,
    ])), true);

    expect($payload['success'])->toBeTrue()
        ->and($payload['label']['columns'])->toBe(2)
        ->and($payload['label']['page_width_mm'])->toEqual(100.0)
        ->and($payload['label']['page_height_mm'])->toEqual(35.0)
        ->and($payload['ui_actions'][1]['show_sheet'])->toBeTrue();
});

test('CreateProductLabelTool acata folha A4 quando ela é informada', function () {
    $tool = new CreateProductLabelTool(app(ProductLabelService::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'name' => 'Duas colunas em A4 IA',
        'paper_preset' => 'custom',
        'label_width_mm' => 50,
        'label_height_mm' => 35,
        'columns' => 2,
        'rows' => 7,
        'page_width_mm' => 210,
        'page_height_mm' => 297,
    ])), true);

    expect($payload['success'])->toBeTrue()
        ->and($payload['label']['page_width_mm'])->toEqual(210.0)
        ->and($payload['label']['page_height_mm'])->toEqual(297.0)
        ->and($payload['label']['columns'])->toBe(2);
});

test('CreateProductLabelTool cria modelo custom com colunas e design', function () {
    $tool = new CreateProductLabelTool(app(ProductLabelService::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'name' => 'Etiqueta 40x20 IA',
        'paper_preset' => 'custom',
        'label_width_mm' => 40,
        'label_height_mm' => 20,
        'columns' => 3,
        'rows' => 8,
        'page_width_mm' => 210,
        'page_height_mm' => 297,
        'design_json' => json_encode([
            'version' => 1,
            'elements' => [[
                'id' => 'nome-1',
                'type' => 'text',
                'x' => 2,
                'y' => 2,
                'w' => 30,
                'h' => 6,
                'content' => '{{produto.nome}}',
                'style' => ['fontSize' => 8],
            ]],
        ]),
    ])), true);

    expect($payload['success'])->toBeTrue()
        ->and($payload['label']['columns'])->toBe(3)
        ->and($payload['label']['label_width_mm'])->toEqual(40.0)
        ->and($payload['ui_actions'])->toContain(['type' => 'reload_list']);

    $this->assertDatabaseHas('product_labels', ['name' => 'Etiqueta 40x20 IA']);
});

test('UpdateProductLabelDesignTool aplica patch de elemento', function () {
    $label = app(ProductLabelService::class)->create([
        'name' => 'Canvas IA',
        'paper_preset' => 'thermal_50x30',
    ]);

    $context = new AiAssistantContext(route: 'settings.product-labels.studio', context: [
        'product_label_id' => $label->id,
    ]);

    $tool = new UpdateProductLabelDesignTool($context, app(ProductLabelService::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'mode' => 'patch',
        'operations_json' => json_encode([
            [
                'op' => 'add_element',
                'element' => [
                    'type' => 'qr',
                    'x' => 32,
                    'y' => 8,
                    'w' => 14,
                    'h' => 14,
                    'content' => '{{produto.gtin}}',
                    'style' => [],
                ],
            ],
        ]),
    ])), true);

    expect($payload['success'])->toBeTrue()
        ->and($payload['applied'])->not->toBeEmpty()
        ->and(collect($payload['label']['design']['elements'])->pluck('type'))->toContain('qr');
});

test('GetProductLabelTool usa modelo do contexto do studio', function () {
    $label = app(ProductLabelService::class)->create([
        'name' => 'Studio contexto',
        'paper_preset' => 'a4_2x5',
    ]);

    $tool = new GetProductLabelTool(
        new AiAssistantContext(route: 'settings.product-labels.studio', context: [
            'product_label_id' => $label->id,
        ]),
        app(ProductLabelService::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['id'])->toBe($label->id)
        ->and($payload['name'])->toBe('Studio contexto');
});

test('UpdateProductLabelTool troca preset e reclampa design', function () {
    $label = app(ProductLabelService::class)->create([
        'name' => 'Troca preset',
        'paper_preset' => 'a4_2x5',
    ]);

    $tool = new UpdateProductLabelTool(
        new AiAssistantContext(context: ['product_label_id' => $label->id]),
        app(ProductLabelService::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'paper_preset' => 'thermal_50x30',
    ])), true);

    expect($payload['success'])->toBeTrue()
        ->and($payload['label']['paper_preset'])->toBe('thermal_50x30')
        ->and($payload['label']['label_width_mm'])->toEqual(50.0);
});

test('mutator de design adiciona e remove elementos', function () {
    $mutator = app(ProductLabelDesignMutator::class);
    $design = PaperPresets::defaultDesign();

    $added = $mutator->applyOperations($design, [
        ['op' => 'add_element', 'element' => ['type' => 'image', 'x' => 40, 'y' => 2, 'w' => 12, 'h' => 10, 'content' => '{{produto.imagem}}']],
    ], 50, 30);

    expect($added['errors'])->toBeEmpty()
        ->and($added['design']['elements'])->toHaveCount(count($design['elements']) + 1);

    $id = $added['design']['elements'][0]['id'];
    $removed = $mutator->applyOperations($added['design'], [
        ['op' => 'delete_element', 'id' => $id],
    ], 50, 30);

    expect($removed['errors'])->toBeEmpty()
        ->and($removed['design']['elements'])->toHaveCount(count($added['design']['elements']) - 1);
});

test('screen agent registry resolve product-labels', function () {
    $definition = app(ScreenAgentRegistry::class)->get('product-labels');

    expect($definition->key())->toBe('product-labels')
        ->and($definition->label())->toBe('Etiquetas');
});

test('mutator aceita nomes de tipo usados pelo modelo para QR Code e formas', function () {
    $mutator = app(ProductLabelDesignMutator::class);

    expect($mutator->normalizeElement(['type' => 'qrcode', 'content' => '{{produto.sku}}'], 50, 30)['type'])->toBe('qr')
        ->and($mutator->normalizeElement(['type' => 'line'], 50, 30))->toMatchArray(['type' => 'shape', 'style' => ['shape' => 'line']]);
});

test('cartão de confirmação do designer descreve as operações em português', function () {
    $label = app(ProductLabelService::class)->create([
        'name' => 'Térmica vitrine',
        'paper_preset' => 'thermal_50x30',
    ]);
    $context = new AiAssistantContext(route: 'settings.product-labels.studio', context: [
        'product_label_id' => $label->id,
    ]);

    $pending = app(AiPendingApprovalService::class)->enrichPendingApprovals([[
        'id' => 'call-1',
        'tool' => 'UpdateProductLabelDesignTool',
        'arguments' => [
            'mode' => 'patch',
            'operations_json' => json_encode([
                ['op' => 'update_element', 'id' => 'default-name', 'patch' => ['style' => ['fontWeight' => 'bold']]],
                ['op' => 'add_element', 'element' => ['type' => 'qrcode', 'content' => '{{produto.sku}}']],
            ]),
        ],
    ]], null, $context);

    $rows = collect($pending[0]['preview'])->map(fn (array $row): string => $row['label'].': '.$row['value'])->all();

    expect($rows)->toContain('Modelo: Térmica vitrine', 'Ajustar Texto com nome do produto: Negrito', 'Adicionar: QR Code com SKU do produto')
        ->and(json_encode($pending[0]['preview']))->not->toContain('operations_json');
});

test('cartão do designer lista os elementos quando a IA redesenha a etiqueta inteira', function () {
    $rows = ProductLabelDesignPreview::rows([
        'mode' => 'replace',
        'design_json' => json_encode(['version' => 1, 'elements' => [
            ['type' => 'text', 'content' => '{{produto.nome}}', 'style' => ['fontWeight' => '700']],
            ['type' => 'qr', 'content' => '{{produto.sku}}'],
        ]]),
    ], null);

    expect(collect($rows)->pluck('value')->all())
        ->toContain('Etiqueta refeita com 2 elemento(s)', 'Texto com nome do produto (negrito)', 'QR Code com SKU do produto');
});
