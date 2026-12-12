<?php

use App\Models\Branch;
use App\Services\Activation\ActivationStructuralValidator;
use App\Support\Activation\DecimalScale;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('NFC-e sem CPF do consumidor não exige documento do destinatário', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '50355890000122'],
            ['name' => 'Filial', 'document' => '50355890000122', 'active' => true, 'is_main' => true],
        );

        $validator = app(ActivationStructuralValidator::class);

        $errors = $validator->validate([
            'document' => [
                'access_key' => str_repeat('3', 44),
                'model' => '65',
            ],
            'participants' => [
                'issuer' => ['document' => '50355890000122'],
                'recipient' => ['document' => ''],
            ],
            'items' => [
                ['total' => '10.00'],
            ],
            'totals' => [
                'subtotal' => '10.00',
            ],
        ]);

        expect($errors)->not->toContain('Documento ausente para recipient.');
    });
});

test('subtotal aceita diferença de até dois centavos por arredondamento', function () {
    expect(DecimalScale::sameMoneyWithinTolerance('252.66', '252.67'))->toBeTrue()
        ->and(DecimalScale::sameMoneyWithinTolerance('100.00', '100.10'))->toBeFalse();
});

test('nota longa aceita centavos acumulados no subtotal e rejeita divergência grande', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '50355890000122'],
            ['name' => 'Filial', 'document' => '50355890000122', 'active' => true, 'is_main' => true],
        );

        $validator = app(ActivationStructuralValidator::class);
        $items = array_fill(0, 112, ['total' => '52.66']);

        $accepted = $validator->validate([
            'document' => [
                'access_key' => str_repeat('3', 44),
                'model' => '55',
            ],
            'participants' => [
                'issuer' => ['document' => '50355890000122'],
                'recipient' => ['document' => '50355890000122'],
            ],
            'items' => $items,
            'totals' => [
                'subtotal' => '5897.89',
            ],
        ]);

        $rejected = $validator->validate([
            'document' => [
                'access_key' => str_repeat('3', 44),
                'model' => '55',
            ],
            'participants' => [
                'issuer' => ['document' => '50355890000122'],
                'recipient' => ['document' => '50355890000122'],
            ],
            'items' => $items,
            'totals' => [
                'subtotal' => '5905.00',
            ],
        ]);

        expect($accepted)->not->toContain('Subtotal dos itens diverge do total de produtos da nota.')
            ->and($rejected)->toContain('Subtotal dos itens diverge do total de produtos da nota.');
    });
});
