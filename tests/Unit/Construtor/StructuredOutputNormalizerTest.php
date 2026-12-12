<?php

use App\Construtor\Agents\StructuredOutputNormalizer;

it('recovers page schema when model returns layout at root', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([
        'name' => 'Equipamentos disponíveis',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                ['id' => 'page-heading', 'type' => 'heading', 'text' => 'Equipamentos', 'level' => 1],
            ],
        ],
    ]);

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('create')
        ->and($result['impossible'])->toBeFalse()
        ->and($result['schema']['name'])->toBe('Equipamentos disponíveis')
        ->and($result['schema']['layout']['components'])->toHaveCount(1);
});

it('recovers patch when model returns operations at root', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([
        'operations' => [
            ['action' => 'update', 'id' => 'page-heading', 'changes' => ['text' => 'Novo título']],
        ],
    ]);

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('patch')
        ->and($result['patch']['operations'])->toHaveCount(1);
});

it('unwraps schemaJson array instead of string', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([
        'assistantMessage' => 'Pronto.',
        'mode' => 'create',
        'impossible' => false,
        'schemaJson' => [
            'name' => 'Clientes',
            'layout' => [
                'type' => 'page',
                'id' => 'page-root',
                'components' => [],
            ],
        ],
    ]);

    expect($result)->not->toBeNull()
        ->and($result['schema']['name'])->toBe('Clientes');
});

it('recovers schema from assistant text json', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([], json_encode([
        'name' => 'Produtos',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [],
        ],
    ], JSON_THROW_ON_ERROR));

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('create')
        ->and($result['schema']['name'])->toBe('Produtos');
});

it('accepts codegen plan without explicit mode field', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([
        'assistantMessage' => 'Plano da tela',
        'planMarkdown' => "## O que você vai ver\n- Kanban\n\nPosso montar essa tela agora?",
        'impossible' => false,
    ]);

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('plan')
        ->and($result['planMarkdown'])->toContain('Kanban');
});

it('accepts schemaOperationsJson as native array', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([
        'assistantMessage' => 'Vou criar as tabelas.',
        'mode' => 'patch',
        'impossible' => false,
        'schemaOperationsJson' => [
            ['action' => 'create_table', 'slug' => 'cr_kanban_columns', 'label' => 'Colunas', 'columns' => []],
        ],
    ]);

    expect($result)->not->toBeNull()
        ->and($result['schemaOperations'])->toHaveCount(1)
        ->and($result['schemaOperations'][0]['slug'])->toBe('cr_kanban_columns');
});

it('falls back to plan mode from plain markdown text', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([], "## Kanban de contas\n\nPosso montar essa tela agora?");

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('plan')
        ->and($result['impossible'])->toBeFalse()
        ->and($result['planMarkdown'])->toContain('Kanban');
});

it('passes through dual plan fields from structured output', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([
        'assistantMessage' => 'Montei um plano.',
        'mode' => 'plan',
        'impossible' => false,
        'planMarkdown' => '## O que você vai ver',
        'planTechnicalMarkdown' => '## GET /api/v1/foo',
    ]);

    expect($result)->not->toBeNull()
        ->and($result['planMarkdown'])->toContain('O que você vai ver')
        ->and($result['planTechnicalMarkdown'])->toContain('/api/v1/foo');
});

it('accepts codegen wrapped output with only assistantMessage and mode plan', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([
        'assistantMessage' => 'Segue o plano.',
        'mode' => 'plan',
        'impossible' => false,
        'planMarkdown' => '## Plano',
    ]);

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('plan')
        ->and($result['files'])->toBeNull();
});

it('infers explain mode when only assistantMessage is present', function () {
    $normalizer = new StructuredOutputNormalizer;

    $result = $normalizer->normalize([
        'assistantMessage' => 'Vou reforçar os filtros de ano e mês na prévia.',
        'impossible' => false,
        'mode' => null,
        'planMarkdown' => null,
    ], '');

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('explain')
        ->and($result['impossible'])->toBeFalse()
        ->and($result['assistantMessage'])->toContain('filtros');
});

it('recovers plan fields from truncated structured json text', function () {
    $normalizer = new StructuredOutputNormalizer;

    $truncated = '{"assistantMessage":"Vou ajustar o plano para incluir filtros por ano e mês.","mode":"plan","impossible":false,"planMarkdown":"## O que você vai ver\\n- Filtros: Ano e Mês\\n\\nPosso montar essa tela agora?","planTechnicalMarkdown":"## GET /api/v1/financial-titles","filesJson":"[{truncated';

    $result = $normalizer->normalize([], $truncated);

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('plan')
        ->and($result['impossible'])->toBeFalse()
        ->and($result['planMarkdown'])->toContain('Ano e Mês')
        ->and($result['assistantMessage'])->toContain('filtros');
});
