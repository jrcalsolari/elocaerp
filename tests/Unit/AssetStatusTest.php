<?php

use App\Enums\AssetStatus;

test('asset status labelFor cobre enum e legado rented', function () {
    expect(AssetStatus::labelFor('available'))->toBe('Disponível');
    expect(AssetStatus::labelFor('with_client'))->toBe('Com cliente');
    expect(AssetStatus::labelFor('rented'))->toBe('Com cliente');
    expect(AssetStatus::labelFor('sold'))->toBe('Vendido');
});

test('asset status catalog inclui todos os casos do enum', function () {
    $catalog = AssetStatus::catalog();

    expect($catalog)->toHaveCount(count(AssetStatus::cases()));
    expect(collect($catalog)->pluck('value')->all())->toContain('available', 'with_client', 'sold');
});
