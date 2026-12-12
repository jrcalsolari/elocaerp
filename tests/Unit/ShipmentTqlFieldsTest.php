<?php

use App\Support\Tql\ShipmentTqlFields;

it('mapeia o campo Enviado em para occurred_at', function () {
    $fields = ShipmentTqlFields::definitions();

    expect($fields['shipped_at']['column'])->toBe('occurred_at')
        ->and($fields['shipped_at']['kind'])->toBe('date')
        ->and($fields['document']['column'])->toBe('origin_document_id')
        ->and($fields['carrier']['kind'])->toBe('party')
        ->and($fields['carrier']['roles'])->toBe(['carrier'])
        ->and(ShipmentTqlFields::labels()['shipped_at'])->toBe('Enviado em');
});
