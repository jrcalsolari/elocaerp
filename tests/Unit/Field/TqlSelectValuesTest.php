<?php

use App\Support\Tql\ChartOfAccountTqlFields;
use App\Support\Tql\FinancialAccountTqlFields;
use App\Support\Tql\PaymentMethodTqlFields;
use App\Support\Tql\TqlSelectValues;

test('traduz códigos de tipo para rótulos em português', function () {
    expect(FinancialAccountTqlFields::typeLabel('bank'))->toBe('Banco')
        ->and(FinancialAccountTqlFields::typeLabel('cash'))->toBe('Caixa')
        ->and(PaymentMethodTqlFields::typeLabel('pix'))->toBe('PIX')
        ->and(PaymentMethodTqlFields::typeLabel('bank_slip'))->toBe('Boleto')
        ->and(ChartOfAccountTqlFields::typeLabel('asset'))->toBe('Ativo')
        ->and(TqlSelectValues::label([['id' => 'x', 'name' => 'X']], 'missing'))->toBe('missing');
});
