<?php

use App\Cnab\CnabBankAdapterFactory;
use App\Cnab\Support\Cnab400ReturnFileBuilder;

test('builder gera retorno CNAB 400 parseável pela lib', function () {
    $content = Cnab400ReturnFileBuilder::build('237', [
        ['our_number' => '000000000046', 'occurrence' => '02', 'amount' => 250.00],
    ]);

    $items = CnabBankAdapterFactory::forBankCode('237')->parseReturn($content);

    expect($items)->toHaveCount(1);
    expect($items[0]->occurrenceCode)->toBe('02');
    expect(trim($items[0]->ourNumber))->toBe('000000000046');
});

test('retorno de liquidação mapeia evento paid', function () {
    $content = Cnab400ReturnFileBuilder::build('237', [
        ['our_number' => '000000000046', 'occurrence' => '06', 'amount' => 250.00],
    ]);

    $items = CnabBankAdapterFactory::forBankCode('237')->parseReturn($content);

    expect($items[0]->event->value)->toBe('paid');
    expect($items[0]->paidAmount)->toBe(250.0);
});

test('fixtures demo existem após prepare-demo', function () {
    $registered = base_path('tests/fixtures/cnab/returns/RET_237_bradesco_registro.RET');

    if (! file_exists($registered)) {
        $this->markTestSkipped('Execute sail artisan cnab:prepare-demo antes deste teste.');
    }

    $content = file_get_contents($registered);
    $items = CnabBankAdapterFactory::forBankCode('237')->parseReturn($content);

    expect($items)->not->toBeEmpty();
});
