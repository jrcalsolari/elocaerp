<?php

use App\Services\Fiscal\SefazConsumptionGuard;
use App\Support\Cache\GlobalCache;

beforeEach(function () {
    config([
        'fiscal.sefaz.fake' => false,
        'fiscal.consumption.per_cnpj_per_minute' => 2,
        'fiscal.consumption.global_per_minute' => 100,
        'fiscal.consumption.same_payload_seconds' => 180,
        'fiscal.consumption.double_click_seconds' => 15,
        'fiscal.consumption.cooldown_minutes' => 60,
    ]);

    GlobalCache::repository()->flush();
});

test('a primeira nota do CNPJ sai na hora e a rajada espera', function () {
    $guard = app(SefazConsumptionGuard::class);

    expect($guard->secondsUntilSlot('12.345'))->toBe(0)
        ->and($guard->secondsUntilSlot('12345'))->toBe(0)
        ->and($guard->secondsUntilSlot('12345'))->toBeGreaterThan(0);
});

test('a mesma NF-e assinada não volta para a SEFAZ na hora', function () {
    $guard = app(SefazConsumptionGuard::class);
    $guard->rememberSend('doc-1', $guard->payloadHash('<nfe/>'));

    expect($guard->secondsUntilResend('doc-1', $guard->payloadHash('<nfe/>')))->toBeGreaterThan(60)
        ->and($guard->secondsUntilResend('doc-1', $guard->payloadHash('<nfe-corrigida/>')))->toBeLessThanOrEqual(15)
        ->and($guard->secondsUntilResend('doc-1', $guard->payloadHash('<nfe-corrigida/>')))->toBeGreaterThan(0);
});

test('consumo indevido bloqueia o CNPJ e só agenda um reenvio', function () {
    $guard = app(SefazConsumptionGuard::class);
    $guard->recordConsumoIndevido('12345678000199');

    expect($guard->cooldownMessage('12345678000199'))->toContain('consumo indevido')
        ->and($guard->cooldownRemainingSeconds('12345678000199'))->toBeGreaterThan(3000)
        ->and($guard->claimAutomaticRetry('doc-1'))->toBeTrue()
        ->and($guard->claimAutomaticRetry('doc-1'))->toBeFalse();
});

test('rejeição 656 já gravada segura o CNPJ sem nova chamada', function () {
    $guard = app(SefazConsumptionGuard::class);
    $guard->absorbStoredRejection('12345678000199', now()->subMinutes(10));

    expect($guard->cooldownRemainingSeconds('12345678000199'))->toBeGreaterThan(40 * 60)
        ->and($guard->cooldownMessage('12345678000199'))->toContain('consumo indevido');
});

test('rejeição antiga não segura a nota para sempre', function () {
    $guard = app(SefazConsumptionGuard::class);
    $guard->absorbStoredRejection('12345678000199', now()->subHours(3));

    expect($guard->cooldownRemainingSeconds('12345678000199'))->toBe(0);
});

test('uma rejeição antiga não encurta o bloqueio que já está valendo', function () {
    $guard = app(SefazConsumptionGuard::class);
    $guard->recordConsumoIndevido('12345678000199');
    $guard->absorbStoredRejection('12345678000199', now()->subMinutes(50));

    expect($guard->cooldownRemainingSeconds('12345678000199'))->toBeGreaterThan(50 * 60);
});

test('cooldown esquecido deixa o CNPJ enviar de novo', function () {
    $guard = app(SefazConsumptionGuard::class);
    $guard->recordConsumoIndevido('12345678000199');
    $guard->forgetCooldown('12345678000199');

    expect($guard->cooldownMessage('12345678000199'))->toBeNull();
});

test('ambiente fake não segura a transmissão', function () {
    config(['fiscal.sefaz.fake' => false]);
    $guard = app(SefazConsumptionGuard::class);
    $guard->recordConsumoIndevido('12345678000199');

    config(['fiscal.sefaz.fake' => true]);

    expect($guard->cooldownMessage('12345678000199'))->toBeNull()
        ->and($guard->secondsUntilSlot('12345678000199'))->toBe(0);
});
