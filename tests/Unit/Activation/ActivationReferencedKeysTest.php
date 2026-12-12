<?php

use App\Services\Activation\ActivationNfeNormalizer;

test('normalizer expõe chaves referenciadas do XML', function () {
    $base = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
    $normalized = app(ActivationNfeNormalizer::class)->normalize($base);

    expect($normalized['references']['referenced_access_keys'])->toBeArray();
});
