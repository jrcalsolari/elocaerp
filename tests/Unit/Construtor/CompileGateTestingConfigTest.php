<?php

use App\Construtor\Codegen\CompileGate;

it('uses lightweight compile gate under phpunit', function () {
    expect(config('construtor.compile_in_tests'))->toBeFalse();

    $result = app(CompileGate::class)->compile([
        'pages/demo/Page.tsx' => <<<'TSX'
import { useState } from 'react';
export default function Page() { return <div />; }
TSX,
    ], 'demo');

    expect($result['valid'])->toBeTrue();
});
