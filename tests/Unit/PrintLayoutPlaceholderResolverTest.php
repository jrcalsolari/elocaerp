<?php

use App\Services\PrintLayouts\PrintLayoutPlaceholderResolver;

test('resolver substitui placeholders aninhados', function () {
    $resolver = new PrintLayoutPlaceholderResolver;

    $data = [
        'parceiro' => ['nome' => 'João Silva'],
        'totais' => ['total' => 'R$ 10,00'],
    ];

    expect($resolver->resolve('parceiro.nome', $data))->toBe('João Silva');
    expect($resolver->resolveString('Total {{totais.total}} para {{parceiro.nome}}', $data))
        ->toBe('Total R$ 10,00 para João Silva');
});

test('visibleWhen filled e empty', function () {
    $resolver = new PrintLayoutPlaceholderResolver;
    $data = ['fiscal' => ['chave' => '123']];

    expect($resolver->isVisible(['field' => 'fiscal.chave', 'op' => 'filled'], $data))->toBeTrue();
    expect($resolver->isVisible(['field' => 'fiscal.protocolo', 'op' => 'empty'], $data))->toBeTrue();
    expect($resolver->isVisible(['field' => 'fiscal.chave', 'op' => 'empty'], $data))->toBeFalse();
});
