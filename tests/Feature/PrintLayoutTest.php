<?php

use App\Enums\PrintDocumentType;
use App\Models\Branch;
use App\Models\FinancialTitle;
use App\Models\PrintLayout;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Support\PrintLayouts\PrintLayoutPresets;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('ensureDefaults cria layouts padrão por tipo', function () {
    app(PrintLayoutService::class)->ensureDefaults();

    expect(PrintLayout::query()->count())->toBe(count(PrintDocumentType::seedable()));
    expect(PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->where('is_default', true)->exists())->toBeTrue();
});

test('carnê formata cnpj telefone e cep da empresa', function () {
    app(PrintLayoutService::class)->ensureDefaults();

    $main = Branch::query()->where('is_main', true)->firstOrFail();
    $main->update([
        'document' => '50355890000122',
        'phone' => '1438489300',
        'address' => [
            'street' => 'RUA BENEDITO DIAS DE ALMEIDA',
            'number' => '276',
            'neighborhood' => 'CENTRO',
            'city' => 'ITATINGA',
            'state' => 'SP',
            'zip_code' => '18690073',
        ],
    ]);

    $this->get(route('financial.boletos.carnes'))
        ->assertOk()
        ->assertSee('50.355.890/0001-22', false)
        ->assertSee('(14) 3848-9300', false)
        ->assertSee('18690-073', false)
        ->assertDontSee('50355890000122', false);
});

test('listagem de layouts de impressão', function () {
    app(PrintLayoutService::class)->ensureDefaults();

    $this->get(route('settings.print-layouts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/PrintLayouts/Index')
            ->has('layouts.data')
        );
});

test('modal studio na listagem carrega props do designer', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();

    $this->get(route('settings.print-layouts.index', [
        '_modal' => 'studio',
        '_record' => $layout->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/PrintLayouts/Index')
            ->has('modalProps.layout')
            ->has('modalProps.fieldCatalog')
            ->where('modalProps.layout.id', $layout->id)
            ->where('modalProps.documentTypeLabel', 'Fatura')
        );
});

test('criar layout redireciona para o studio', function () {
    $response = $this->post(route('settings.print-layouts.store'), [
        'name' => 'Fatura customizada',
        'document_type' => 'invoice',
        'paper_preset' => 'a4',
        'active' => true,
    ]);

    $layout = PrintLayout::query()->where('name', 'Fatura customizada')->first();
    $response->assertRedirect(route('settings.print-layouts.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'studio',
            'recordId' => $layout->id,
            'data' => [],
        ]);
});

test('studio de proposta carrega sem erro de catalogo', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Proposal)->first();

    $this->get(route('settings.print-layouts.studio', $layout))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/PrintLayouts/Studio/PrintLayoutStudio')
            ->has('fieldCatalog')
            ->has('pdfPreviewUrl')
            ->where('documentTypeLabel', 'Proposta')
            ->where('fieldCatalog', function ($catalog) {
                $keys = collect($catalog)->pluck('key');

                return $keys->contains('documento.validade')
                    && $keys->contains('vendedor.nome')
                    && ! $keys->contains('documento.pedido_compra')
                    && ! $keys->contains('documento.empenho')
                    && ! $keys->contains('documento.inicio');
            })
        );
});

test('studio persiste design json', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();

    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'][] = [
        'id' => 'test-block',
        'type' => 'paragraph',
        'align' => 'left',
        'runs' => [['text' => 'Teste', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
    ];

    $this->put(route('settings.print-layouts.design.update', $layout), [
        'design' => $design,
    ])->assertRedirect();

    $saved = $layout->fresh()->normalizedDesign();
    expect($saved['body']['blocks'])->not->toBeEmpty();
    expect($saved['header']['default']['blocks'])->not->toBeEmpty();
    expect($saved['footer']['default']['blocks'])->not->toBeEmpty();
});

test('preview sample retorna html', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();

    $this->get(route('settings.print-layouts.preview', $layout))
        ->assertOk()
        ->assertSee('FATURA', false);
});

test('preview format pdf retorna application/pdf', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();

    $response = $this->get(route('settings.print-layouts.preview', $layout).'?format=pdf');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
});

test('impressão de fatura usa layout padrão', function () {
    app(PrintLayoutService::class)->ensureDefaults();

    $title = FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'Fatura teste layout',
        'amount' => 250,
        'due_date' => now()->addDays(7)->toDateString(),
    ]);

    $this->get(route('financial.titles.invoice', $title))
        ->assertOk()
        ->assertSee('Fatura teste layout')
        ->assertSee('FATURA', false);
});

test('definir padrão desmarca outro layout do mesmo tipo', function () {
    app(PrintLayoutService::class)->ensureDefaults();

    $custom = PrintLayout::query()->create([
        'name' => 'Outro padrão',
        'document_type' => PrintDocumentType::Receipt,
        'paper_preset' => 'a4',
        'page_width_mm' => 210,
        'page_height_mm' => 297,
        'orientation' => 'portrait',
        'active' => true,
        'is_default' => false,
        'is_system' => false,
        'design' => PrintLayoutPresets::for(PrintDocumentType::Receipt),
    ]);

    $this->post(route('settings.print-layouts.set-default', $custom))->assertRedirect();

    expect($custom->fresh()->is_default)->toBeTrue();
    expect(PrintLayout::query()->where('document_type', PrintDocumentType::Receipt)->where('is_default', true)->count())->toBe(1);
});
