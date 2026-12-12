<?php

use App\Models\SlaPolicy;

test('normalize targets converte lista com priority para mapa P1 a P4', function () {
    $normalized = SlaPolicy::normalizeTargets([
        ['priority' => 'high', 'first_response_minutes' => 30, 'resolution_minutes' => 240],
        ['priority' => 'medium', 'first_response_minutes' => 60, 'resolution_minutes' => 480],
        ['priority' => 'low', 'first_response_minutes' => 120, 'resolution_minutes' => 960],
    ]);

    expect($normalized)->toHaveKeys(['critical', 'high', 'medium', 'low'])
        ->and($normalized['critical'])->toBe(SlaPolicy::defaultTargets()['critical'])
        ->and($normalized['high']['first_response_minutes'])->toBe(30)
        ->and($normalized['medium']['resolution_minutes'])->toBe(480)
        ->and($normalized['low']['first_response_minutes'])->toBe(120);
});

test('normalize targets preserva mapa já no formato do modal', function () {
    $source = SlaPolicy::defaultTargets();
    $source['critical']['first_response_minutes'] = 15;

    expect(SlaPolicy::normalizeTargets($source)['critical']['first_response_minutes'])->toBe(15)
        ->and(SlaPolicy::normalizeTargets($source)['low']['resolution_minutes'])->toBe(7200);
});
