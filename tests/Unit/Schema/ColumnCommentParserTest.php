<?php

use App\Enums\PartnerType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\ColumnCommentParser;

test('parse empty comment returns empty structure', function () {
    $parsed = ColumnCommentParser::parse(null);

    expect($parsed['purpose'])->toBe('')
        ->and($parsed['enum_values'])->toBe([])
        ->and($parsed['foreign_key'])->toBeNull();
});

test('parse partner type comment extracts enum and ref', function () {
    $comment = ColumnCommentBuilder::forEnum('Tipo de pessoa do parceiro', PartnerType::class);
    $parsed = ColumnCommentParser::parse($comment);

    expect($parsed['purpose'])->toBe('Tipo de pessoa do parceiro')
        ->and($parsed['enum_values'])->toHaveKeys(['pf', 'pj', 'foreign', 'simplified'])
        ->and($parsed['enum_values']['pj'])->toBe('Pessoa jurídica')
        ->and($parsed['php_ref'])->toBe(PartnerType::class);
});

test('parse foreign key and logical foreign key', function () {
    $comment = ColumnCommentBuilder::make('Finalidade do endereço')
        ->logicalFk('address_types', 'name')
        ->build();

    $parsed = ColumnCommentParser::parse($comment);

    expect($parsed['logical_foreign_key'])->toBe('address_types.name')
        ->and($parsed['foreign_key'])->toBeNull();
});

test('parse format metadata', function () {
    $comment = ColumnCommentBuilder::make('CEP do endereço')
        ->format('8 dígitos sem máscara')
        ->build();

    $parsed = ColumnCommentParser::parse($comment);

    expect($parsed['format'])->toBe('8 dígitos sem máscara');
});

test('builder forEnum produces parseable enum segment', function () {
    $comment = ColumnCommentBuilder::forEnum('Tipo de pessoa do parceiro', PartnerType::class);

    expect($comment)->toContain('Enum: pf=Pessoa física')
        ->and($comment)->toContain('Ref: '.PartnerType::class);
});

test('builder fk appends foreign key metadata', function () {
    $comment = ColumnCommentBuilder::make('Parceiro vinculado')
        ->fk('partners')
        ->build();

    expect(ColumnCommentParser::parse($comment)['foreign_key'])->toBe('partners.id');
});
