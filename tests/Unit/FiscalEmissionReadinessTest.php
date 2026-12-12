<?php

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Services\Fiscal\CertificateA1Service;

test('setupRequirements exige certificado para nf-e', function () {
    $branch = new Branch([
        'certificate_path' => null,
        'csc' => 'token',
        'csc_id' => '1',
        'municipal_registration' => '123',
    ]);

    $service = app(CertificateA1Service::class);

    expect($service->setupRequirements($branch, FiscalDocumentType::Nfe))
        ->toHaveKey('branch.certificate');
});

test('setupRequirements exige csc para nfce', function () {
    $branch = new Branch([
        'certificate_path' => null,
        'csc' => null,
        'csc_id' => null,
    ]);

    $service = app(CertificateA1Service::class);

    $errors = $service->setupRequirements($branch, FiscalDocumentType::Nfce);

    expect($errors)->toHaveKey('branch.csc');
});

test('setupRequirements exige inscrição municipal para nfse', function () {
    $branch = new Branch([
        'certificate_path' => null,
        'municipal_registration' => null,
    ]);

    $service = app(CertificateA1Service::class);

    $errors = $service->setupRequirements($branch, FiscalDocumentType::Nfse);

    expect($errors)->toHaveKey('branch.municipal_registration');
});
