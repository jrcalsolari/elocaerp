<?php

use App\Ai\Agents\PrintLayoutCopilotAgent;
use App\Enums\PrintDocumentType;
use App\Models\PrintLayout;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Services\PrintLayouts\PrintLayoutStudioChatService;
use App\Support\PrintLayouts\PrintLayoutPresets;
use App\Support\PrintLayouts\PrintLayoutStudioLocalMutator;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['ai.providers.openai.key' => null]);
    actingAsTenantUser();
});

function fakePrintLayoutAgent(array ...$responses): void
{
    PrintLayoutCopilotAgent::fake($responses);
}

function printLayoutAgentPatchResponse(array $patch, string $message = 'Atualizei o layout.'): array
{
    return [
        'assistantMessage' => $message,
        'mode' => 'patch',
        'impossible' => false,
        'patchJson' => json_encode($patch, JSON_THROW_ON_ERROR),
    ];
}

function printLayoutAgentExplainResponse(string $message = 'Não consigo fazer isso.'): array
{
    return [
        'assistantMessage' => $message,
        'mode' => 'explain',
        'impossible' => true,
        'impossibleReason' => $message,
    ];
}

test('studio chat aplica patch e retorna design sem salvar no banco', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $originalJson = json_encode($layout->design);

    fakePrintLayoutAgent(printLayoutAgentPatchResponse([
        'operations' => [
            [
                'action' => 'add_block',
                'region' => 'footer',
                'variant' => 'default',
                'block' => [
                    'type' => 'signature',
                    'label' => 'Assinatura do cliente',
                    'namePlaceholder' => '{{parceiro.nome}}',
                ],
            ],
        ],
    ], 'Adicionei a assinatura no rodapé.'));

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'Adicione uma assinatura no rodapé',
        'design' => $design,
        'active_region' => 'body',
        'active_variant' => 'default',
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', true)
        ->assertJsonPath('assistantMessage', 'Adicionei a assinatura no rodapé.')
        ->assertJsonPath('conversation.messages.0.role', 'user')
        ->assertJsonPath('conversation.messages.1.role', 'assistant');

    $returnedDesign = $response->json('design');
    expect($returnedDesign['footer']['default']['blocks'])->not->toBeEmpty();

    $layout->refresh();
    expect(json_encode($layout->design))->toBe($originalJson);
});

test('studio chat explain não altera design', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);

    fakePrintLayoutAgent(printLayoutAgentExplainResponse('Esse campo não existe neste documento.'));

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'Adicione o campo magico.xyz',
        'design' => $design,
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', false)
        ->assertJsonPath('assistantMessage', 'Esse campo não existe neste documento.');
});

test('studio chat exige autenticação', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();

    auth()->logout();

    $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'Centralize o título',
        'design' => PrintLayoutPresets::for(PrintDocumentType::Invoice),
    ])->assertUnauthorized();
});

test('lista conversas do studio por layout', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();

    fakePrintLayoutAgent(printLayoutAgentExplainResponse('Ok.'));

    $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'Olá',
        'design' => PrintLayoutPresets::for(PrintDocumentType::Invoice),
    ])->assertOk();

    $this->getJson(route('settings.print-layouts.studio.chat.conversations', $layout))
        ->assertOk()
        ->assertJsonCount(1, 'conversations');
});

function printLayoutAgentReplaceResponse(array $design, string $message = 'Redesenhei o layout enterprise.'): array
{
    return [
        'assistantMessage' => $message,
        'mode' => 'replace',
        'impossible' => false,
        'designJson' => json_encode($design, JSON_THROW_ON_ERROR),
    ];
}

test('studio chat replace enterprise aplica design com boxes e banners', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();
    $enterprise = PrintLayoutPresets::enterpriseInvoice();

    fakePrintLayoutAgent(printLayoutAgentReplaceResponse($enterprise));

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'Faça um layout enterprise moderno',
        'design' => PrintLayoutPresets::for(PrintDocumentType::Invoice),
        'active_region' => 'body',
        'active_variant' => 'default',
    ]);

    $response->assertOk()->assertJsonPath('applied', true);
    $design = $response->json('design');

    $collectTypes = function (array $blocks) use (&$collectTypes): array {
        $types = [];
        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }
            $types[] = $block['type'] ?? '';
            if (($block['type'] ?? '') === 'columns') {
                foreach ($block['columns'] ?? [] as $col) {
                    $types = array_merge($types, $collectTypes($col['blocks'] ?? []));
                }
            }
            if (($block['type'] ?? '') === 'box') {
                $types = array_merge($types, $collectTypes($block['blocks'] ?? []));
            }
        }

        return $types;
    };

    $types = $collectTypes($design['body']['blocks'] ?? []);

    expect($types)->toContain('box')
        ->and($types)->toContain('columns')
        ->and($design['page']['headerBand']['fill'] ?? null)->toBe('#2563eb');
});

test('pedido bonito/moderno aplica fallback enterprise quando IA nao muda nada', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Proposal)->first();

    $linear = PrintLayoutPresets::for(PrintDocumentType::Sale); // layout linear simples
    // força design linear no contexto da proposta
    $linear['body']['blocks'] = [
        [
            'id' => 'only-title',
            'type' => 'paragraph',
            'align' => 'left',
            'runs' => [[
                'text' => 'Proposta simples',
                'bold' => true,
                'italic' => false,
                'underline' => false,
                'strike' => false,
                'color' => '#111827',
                'background' => null,
                'fontFamily' => 'Arial',
                'fontSizePt' => 14,
                'link' => null,
            ]],
            'spaceBeforePt' => 0,
            'spaceAfterPt' => 8,
            'lineHeight' => 1.15,
            'indentLeftMm' => 0,
            'indentRightMm' => 0,
            'indentFirstMm' => 0,
        ],
    ];

    // 1ª resposta: replace vazio (noop); 2ª: também noop → fallback
    fakePrintLayoutAgent(
        [
            'assistantMessage' => 'Ok',
            'mode' => 'replace',
            'impossible' => false,
            'designJson' => '',
        ],
        [
            'assistantMessage' => 'Ok',
            'mode' => 'replace',
            'impossible' => false,
            'designJson' => '',
        ],
    );

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'preciso que você deixe esse layout bonito, moderno e elegante',
        'design' => $linear,
        'active_region' => 'body',
        'active_variant' => 'default',
    ]);

    $response->assertOk()->assertJsonPath('applied', true);
    $design = $response->json('design');
    $message = $response->json('assistantMessage');

    expect($message)->not->toContain('Não precisei alterar')
        ->and($design['page']['headerBand']['fill'] ?? null)->not->toBeEmpty();
});

test('detecta pedido de redesign visual', function () {
    expect(PrintLayoutStudioChatService::isVisualRedesignRequest(
        'preciso que você deixe esse layout bonito, moderno e elegante'
    ))->toBeTrue()
        ->and(PrintLayoutStudioChatService::isVisualRedesignRequest(
            'adicione assinatura no rodapé'
        ))->toBeFalse()
        ->and(PrintLayoutStudioChatService::isVisualRedesignRequest(
            'melhore o alinhamento do título'
        ))->toBeFalse();
});

test('studio chat remove marca dagua rascunho localmente sem ia', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Contract)->first();
    $design = PrintLayoutPresets::for(PrintDocumentType::Contract);
    $design['page']['watermark'] = [
        'text' => 'RASCUNHO',
        'color' => '#9ca3af',
        'opacity' => 0.12,
        'rotateDeg' => -30,
    ];

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'tira a palavra rascunho do meio do layout',
        'design' => $design,
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', true)
        ->assertJsonPath('assistantMessage', 'Removi a marca d\'água do layout. Salve para persistir.');

    expect($response->json('design.page.watermark'))->toBeNull();
});

test('detecta pedido para remover marca dagua', function () {
    expect(PrintLayoutStudioChatService::isRemoveWatermarkRequest(
        'tira a palavra rascunho do layout'
    ))->toBeTrue()
        ->and(PrintLayoutStudioChatService::isRemoveWatermarkRequest(
            'adicione assinatura no rodapé'
        ))->toBeFalse();
});

test('detecta pedido natural de local e data por extenso', function () {
    expect(PrintLayoutStudioLocalMutator::isAddPlaceAndDateRequest(
        'coloca o local e data por extenso antes das assinaturas'
    ))->toBeTrue()
        ->and(PrintLayoutStudioLocalMutator::isAddPlaceAndDateRequest(
            'antes das assinaturas coloca o municipio e data por extenso'
        ))->toBeTrue()
        ->and(PrintLayoutStudioLocalMutator::isAddPlaceAndDateRequest(
            'adicione assinatura no rodapé'
        ))->toBeFalse();
});

test('studio chat adiciona local e data por extenso localmente sem ia', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Contract)->first();
    $design = PrintLayoutPresets::for(PrintDocumentType::Contract);

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'coloca o local e data por extenso antes das assinaturas',
        'design' => $design,
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', true)
        ->assertJsonPath('assistantMessage', 'Adicionei município e data por extenso antes das assinaturas. Salve para persistir.');

    $blocks = $response->json('design.body.blocks') ?? [];
    $signatureIndex = collect($blocks)->search(fn ($b) => ($b['type'] ?? '') === 'signature');
    expect($signatureIndex)->toBeInt()->toBeGreaterThan(0);

    $beforeSignatures = array_slice($blocks, 0, $signatureIndex);
    $placeDate = collect($beforeSignatures)
        ->reverse()
        ->first(function ($b) {
            if (($b['type'] ?? '') !== 'paragraph') {
                return false;
            }
            $paths = collect($b['runs'] ?? [])
                ->filter(fn ($r) => ($r['type'] ?? '') === 'placeholder')
                ->pluck('path')
                ->all();

            return in_array('filial.municipio', $paths, true)
                && in_array('data.extenso', $paths, true);
        });

    expect($placeDate)->not->toBeNull();
    $paths = collect($placeDate['runs'] ?? [])
        ->filter(fn ($r) => ($r['type'] ?? '') === 'placeholder')
        ->pluck('path')
        ->all();

    expect($paths)->toContain('filial.municipio')
        ->and($paths)->toContain('data.extenso')
        ->and($placeDate['align'] ?? null)->toBe('right');
});

test('studio chat gera clausulas robustas de contrato localmente sem ia', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Contract)->first();
    $design = PrintLayoutPresets::for(PrintDocumentType::Contract);

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'preciso que você seja um advogado especialista senior com no minimo 15 clausulas robustas',
        'design' => $design,
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', true);

    $blocks = $response->json('design.body.blocks') ?? [];
    $paragraphs = collect($blocks)->where('type', 'paragraph')->values();
    $texts = $paragraphs->map(fn ($b) => collect($b['runs'] ?? [])->pluck('text')->filter()->implode(''))->all();
    $unique = array_unique(array_map(fn ($t) => substr(strtolower($t), 0, 80), $texts));

    expect($paragraphs->count())->toBeGreaterThanOrEqual(16)
        ->and(count($unique))->toBe(count($texts))
        ->and(collect($texts)->filter(fn ($t) => str_starts_with($t, '1. DO OBJETO'))->count())->toBe(1);
});

test('studio chat remove clausulas duplicadas localmente sem ia', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Contract)->first();
    $design = PrintLayoutPresets::for(PrintDocumentType::Contract);

    $duplicate = PrintLayoutPresets::makeParagraph('1. DO OBJETO — Cláusula duplicada de teste.');
    $design['body']['blocks'][] = $duplicate;
    $design['body']['blocks'][] = PrintLayoutPresets::makeParagraph('1. DO OBJETO — Cláusula duplicada de teste.');

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'ainda tem clausulas repetidas',
        'design' => $design,
    ]);

    $response->assertOk()->assertJsonPath('applied', true);

    $paragraphs = collect($response->json('design.body.blocks'))->where('type', 'paragraph');
    $texts = $paragraphs->map(fn ($b) => collect($b['runs'] ?? [])->pluck('text')->filter()->implode(''))->all();
    $duplicates = array_filter(array_count_values($texts), fn ($c) => $c > 1);

    expect($duplicates)->toBeEmpty();
});

test('studio chat remove blocos duplicados em fatura localmente sem ia', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'][] = PrintLayoutPresets::makeParagraph('Observação importante sobre o pagamento.');
    $design['body']['blocks'][] = PrintLayoutPresets::makeParagraph('Observação importante sobre o pagamento.');

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'tem paragrafos repetidos no corpo',
        'design' => $design,
    ]);

    $response->assertOk()->assertJsonPath('applied', true);

    $paragraphs = collect($response->json('design.body.blocks'))->where('type', 'paragraph');
    $texts = $paragraphs->map(fn ($b) => collect($b['runs'] ?? [])->pluck('text')->filter()->implode(''))->all();
    $duplicates = array_filter(array_count_values($texts), fn ($c) => $c > 1);

    expect($duplicates)->toBeEmpty();
});

test('studio chat nao mente sucesso quando patch da ia nao altera design', function () {
    app(PrintLayoutService::class)->ensureDefaults();
    $layout = PrintLayout::query()->where('document_type', PrintDocumentType::Invoice)->first();
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);

    $noopPatch = printLayoutAgentPatchResponse([
        'operations' => [
            [
                'action' => 'update_block',
                'blockId' => 'id-inexistente-xyz',
                'changes' => ['align' => 'center'],
            ],
        ],
    ], 'Atualizei o layout conforme solicitado. Salve para persistir.');

    fakePrintLayoutAgent($noopPatch, $noopPatch, $noopPatch);

    $response = $this->postJson(route('settings.print-layouts.studio.chat', $layout), [
        'message' => 'centralize o bloco inexistente',
        'design' => $design,
    ]);

    $response->assertOk()
        ->assertJsonPath('applied', false);

    expect($response->json('assistantMessage'))->toContain('Não consegui aplicar');
});
