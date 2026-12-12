<?php

use App\Construtor\Codegen\GeneratedCodeValidator;
use App\Construtor\Codegen\SecurityGate;

it('rejects xss payloads in generated code', function () {
    $validator = app(GeneratedCodeValidator::class);

    $errors = $validator->validate([
        'pages/x/Page.tsx' => 'const html = "<script>alert(1)</script>";',
    ]);

    expect($errors)->not->toBeEmpty();
});

it('accepts a documented api path when the query string is in the path', function () {
    $gate = app(SecurityGate::class);

    $code = <<<'TSX'
import { requestApi } from '@/utils/apiV1Client';
export default function Page() {
  requestApi({ method: 'GET', path: '/api/v1/cockpit/metrics?tab=geral' });
  return null;
}
TSX;

    expect($gate->validate(['pages/x/Page.tsx' => $code])['valid'])->toBeTrue();
});

it('rejects invented api paths in codegen files', function () {
    $gate = app(SecurityGate::class);

    $code = <<<'TSX'
import { requestApi } from '@/utils/apiV1Client';
export default function Page() {
  requestApi({ method: 'GET', path: '/api/v1/invented-resource' });
  return null;
}
TSX;

    $result = $gate->validate(['pages/x/Page.tsx' => $code]);

    expect($result['valid'])->toBeFalse();
});

it('rejects router.post for mutations', function () {
    $gate = app(SecurityGate::class);

    $code = <<<'TSX'
import { router } from '@inertiajs/react';
export default function Page() {
  router.post(route('partners.store'));
  return null;
}
TSX;

    expect($gate->validate(['pages/x/Page.tsx' => $code])['valid'])->toBeFalse();
});

it('rejects eval in generated code', function () {
    $gate = app(SecurityGate::class);

    expect($gate->validate(['pages/x/Page.tsx' => 'eval("1+1");'])['valid'])->toBeFalse();
});

it('rejects generic repeated outros labels in charts', function () {
    $gate = app(SecurityGate::class);

    $code = <<<'TSX'
import { Chart } from '@/Components/Chart';
export default function Page() {
  return <Chart chartType="pie" title="Categorias" series={[{ label: 'Outro', value: 1 }, { label: 'Outro', value: 2 }]} />;
}
TSX;

    expect($gate->validate(['pages/x/Page.tsx' => $code])['valid'])->toBeFalse();
});
