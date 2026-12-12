<?php

use App\Services\Ai\VoiceSpeechTextFormatter;

test('VoiceSpeechTextFormatter converte R$ com milhar para extenso', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Total de R$ 1.774,00 no período.'))
        ->toBe('Total de mil setecentos e setenta e quatro reais no período.');
});

test('VoiceSpeechTextFormatter converte valor com centavos', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Saldo de R$ 127,50 hoje.'))
        ->toBe('Saldo de cento e vinte e sete reais e cinquenta centavos hoje.');
});

test('VoiceSpeechTextFormatter converte valor seguido de reais', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Faturamento de 1.774 reais no mês.'))
        ->toBe('Faturamento de mil setecentos e setenta e quatro reais no mês.');
});

test('VoiceSpeechTextFormatter preserva texto já por extenso', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    $input = 'Você faturou cento e vinte e sete reais neste mês.';

    expect($formatter->format($input))->toBe($input);
});

test('VoiceSpeechTextFormatter soletrar CNPJ formatado', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('O CNPJ cadastrado é 27.941.003/0001-86.'))
        ->toBe('O CNPJ cadastrado é vinte e sete, novecentos e quarenta e um, zero zero três, barra, zero zero zero um, traço, oitenta e seis.');
});

test('VoiceSpeechTextFormatter soletrar CPF formatado', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('CPF 123.456.789-09 confirmado.'))
        ->toBe('CPF cento e vinte e três, quatrocentos e cinquenta e seis, setecentos e oitenta e nove, traço, zero nove confirmado.');
});

test('VoiceSpeechTextFormatter soletrar CEP formatado', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('CEP 01310-100 na ficha.'))
        ->toBe('CEP zero um três um zero, traço, cem na ficha.');
});

test('VoiceSpeechTextFormatter soletrar telefone formatado', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Telefone (11) 99999-0000 cadastrado.'))
        ->toBe('Telefone onze nove nove nove nove nove zero zero zero zero cadastrado.');
});

test('VoiceSpeechTextFormatter soletrar CNPJ parcial ou mal formatado', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Busquei pelo 86.000.149/72.'))
        ->toBe('Busquei pelo oitenta e seis, zero zero zero, cento e quarenta e nove, barra, setenta e dois.');
});

test('VoiceSpeechTextFormatter soletrar documento após rótulo CNPJ', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('CNPJ: 10.000.228/0001-35'))
        ->toBe('CNPJ: dez, zero zero zero, duzentos e vinte e oito, barra, zero zero zero um, traço, trinta e cinco');
});

test('VoiceSpeechTextFormatter converte quantidades e datas para português', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Você tem 19 títulos a vencer em 10/09/2026.'))
        ->toBe('Você tem dezenove títulos a vencer em dez de setembro de dois mil e vinte e seis.');
});

test('VoiceSpeechTextFormatter converte valores com milhar sem símbolo de moeda', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Total de 3.200,00 em fretes.'))
        ->toBe('Total de três mil e duzentos reais em fretes.');
});

test('VoiceSpeechTextFormatter converte números de referência com hash', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Frete andaimes #20 concluído.'))
        ->toBe('Frete andaimes número vinte concluído.');
});

test('VoiceSpeechTextFormatter preserva itens numerados de lista', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format("1. Frete\n2. Compra"))
        ->toBe("1. Frete\n2. Compra");
});

test('VoiceSpeechTextFormatter fala datas ISO por extenso, sem quebrar os dígitos', function () {
    $formatter = app(VoiceSpeechTextFormatter::class);

    expect($formatter->format('Vence em 2026-12-07.'))
        ->toBe('Vence em sete de dezembro de dois mil e vinte e seis.');
});
