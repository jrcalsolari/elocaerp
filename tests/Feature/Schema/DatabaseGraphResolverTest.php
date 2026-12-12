<?php

use App\Ai\Catalog\DatabaseSchemaCatalog;
use App\Enums\PartnerType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\ColumnCommentParser;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('resolveGraph depth 1 inclui partner_addresses via inbound fk', function () {
    $graph = app(DatabaseSchemaCatalog::class)->resolveGraph('partners', 1);

    expect($graph['root_tables'])->toBe(['partners'])
        ->and($graph['tables'])->toHaveKey('partners')
        ->and($graph['tables'])->toHaveKey('partner_addresses');

    $edgeTargets = collect($graph['graph']['edges'])->pluck('to')->all();

    expect($edgeTargets)->toContain('partners.id');
});

test('resolveGraph depth 2 inclui partner_origins via outbound fk', function () {
    $graph = app(DatabaseSchemaCatalog::class)->resolveGraph('partners', 2);

    expect($graph['tables'])->toHaveKey('partner_origins');
});

test('resolveGraph depth 0 retorna so raiz', function () {
    $graph = app(DatabaseSchemaCatalog::class)->resolveGraph('partners', 0);

    expect($graph['tables'])->toHaveKey('partners')
        ->and($graph['tables']['partners']['depth'])->toBe(0);
});

test('resolveGraph com depth alto completa sem erro', function () {
    $graph = app(DatabaseSchemaCatalog::class)->resolveGraph('partners', 4);

    expect($graph['tables'])->toHaveKey('partners')
        ->and($graph['graph']['edges'])->not->toBeEmpty();
});

test('comentario enum parseado aparece nas colunas mysql quando disponivel', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL para COLUMN_COMMENT.');
    }

    $graph = app(DatabaseSchemaCatalog::class)->resolveGraph('partners', 1);
    $typeColumn = collect($graph['tables']['partners']['columns'] ?? [])
        ->firstWhere('name', 'type');

    if ($typeColumn === null) {
        $this->markTestSkipped('Coluna partners.type não encontrada.');
    }

    expect($typeColumn['parsed']['enum_values'] ?? [])->not->toBeEmpty();
});

test('parser roundtrip enum fk format', function () {
    $comment = ColumnCommentBuilder::make('Teste')
        ->enum(PartnerType::class)
        ->fk('partners')
        ->format('UUID v4')
        ->ref(PartnerType::class)
        ->build();

    $parsed = ColumnCommentParser::parse($comment);

    expect($parsed['foreign_key'])->toBe('partners.id')
        ->and($parsed['format'])->toBe('UUID v4')
        ->and($parsed['php_ref'])->toBe(PartnerType::class);
});

test('sqlite carrega colunas via pragma', function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Teste específico para SQLite.');
    }

    expect(Schema::hasTable('partners'))->toBeTrue();

    $graph = app(DatabaseSchemaCatalog::class)->resolveGraph('partners', 1);

    expect($graph['tables']['partners']['columns'])->not->toBeEmpty();
});
