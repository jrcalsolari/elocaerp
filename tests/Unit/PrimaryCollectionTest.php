<?php

use App\Support\Partner\PrimaryCollection;
use Illuminate\Validation\ValidationException;

test('normalizeSinglePrimary mantém apenas o primeiro principal', function () {
    $items = [
        ['name' => 'A', 'is_primary' => true],
        ['name' => 'B', 'is_primary' => true],
        ['name' => 'C', 'is_primary' => false],
    ];

    $normalized = PrimaryCollection::normalizeSinglePrimary($items);

    expect($normalized[0]['is_primary'])->toBeTrue()
        ->and($normalized[1]['is_primary'])->toBeFalse()
        ->and($normalized[2]['is_primary'])->toBeFalse();
});

test('assertSinglePrimary rejeita múltiplos principais', function () {
    PrimaryCollection::assertSinglePrimary(
        [
            ['street' => 'A', 'is_primary' => true],
            ['street' => 'B', 'is_primary' => true],
        ],
        'addresses',
        'Só é permitido um endereço principal.',
    );
})->throws(ValidationException::class);

test('assertPrimaryBeforeSecondary exige principal quando há secundários', function () {
    PrimaryCollection::assertPrimaryBeforeSecondary(
        [
            ['street' => 'A', 'is_primary' => false],
            ['street' => 'B', 'is_primary' => false],
        ],
        [PrimaryCollection::class, 'isFilledAddress'],
        'addresses',
        'Informe um endereço principal antes de cadastrar outros endereços.',
    );
})->throws(ValidationException::class);

test('promoteSoleFilledPrimary marca o único item preenchido como principal', function () {
    $items = PrimaryCollection::promoteSoleFilledPrimary(
        [
            ['street' => 'Rua A', 'is_primary' => false],
        ],
        [PrimaryCollection::class, 'isFilledAddress'],
    );

    expect($items[0]['is_primary'])->toBeTrue();
});

test('promoteSoleFilledPrimary não escolhe principal quando há vários itens sem flag', function () {
    $items = PrimaryCollection::promoteSoleFilledPrimary(
        [
            ['street' => 'Rua A', 'is_primary' => false],
            ['street' => 'Rua B', 'is_primary' => false],
        ],
        [PrimaryCollection::class, 'isFilledAddress'],
    );

    expect($items[0]['is_primary'])->toBeFalse()
        ->and($items[1]['is_primary'])->toBeFalse();
});

test('assertPrimaryBeforeSecondary permite item único sem principal', function () {
    PrimaryCollection::assertPrimaryBeforeSecondary(
        [
            ['street' => 'A', 'is_primary' => false],
        ],
        [PrimaryCollection::class, 'isFilledAddress'],
        'addresses',
        'Informe um endereço principal antes de cadastrar outros endereços.',
    );

    expect(true)->toBeTrue();
});
