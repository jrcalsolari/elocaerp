<?php

use App\Support\Activation\ActivationExecution;

test('ActivationExecution restaura após run mesmo com exceção', function () {
    expect(ActivationExecution::isActive())->toBeFalse();

    try {
        ActivationExecution::run(function () {
            expect(ActivationExecution::isActive())->toBeTrue();

            throw new RuntimeException('falha');
        });
    } catch (RuntimeException) {
        // esperado
    }

    expect(ActivationExecution::isActive())->toBeFalse();
});

test('suspend e resume isolam contexto para outro job na mesma requisição', function () {
    ActivationExecution::run(function () {
        expect(ActivationExecution::isActive())->toBeTrue();

        ActivationExecution::suspendForNewExecution();
        expect(ActivationExecution::isActive())->toBeFalse();

        ActivationExecution::resumeSuspendedExecution();
        expect(ActivationExecution::isActive())->toBeTrue();
    });

    expect(ActivationExecution::isActive())->toBeFalse();
});
