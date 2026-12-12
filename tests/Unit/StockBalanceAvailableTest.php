<?php

use App\Models\StockBalance;

test('disponivel da posicao e saldo menos reservado', function () {
    $balance = new StockBalance([
        'quantity' => 10,
        'reserved_quantity' => 3,
    ]);

    expect($balance->available)->toBe(7.0);
});

test('disponivel pode ser zero quando tudo esta reservado', function () {
    $balance = new StockBalance([
        'quantity' => 4,
        'reserved_quantity' => 4,
    ]);

    expect($balance->available)->toBe(0.0);
});
