<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Services\Fiscal\AutoFiscalEmissionService;
use App\Services\Fiscal\FiscalBillingService;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\FiscalSettingService;

test('AutoFiscalEmissionService não emite quando modo está desabilitado', function () {
    $settings = Mockery::mock(FiscalSettingService::class);
    $settings->shouldReceive('autoEmitServiceOrderNfseMode')->andReturn('0');

    $billing = Mockery::mock(FiscalBillingService::class);
    $billing->shouldNotReceive('createFromDocument');

    $service = new AutoFiscalEmissionService(
        $settings,
        $billing,
        Mockery::mock(FiscalDocumentService::class),
    );

    $document = CommercialDocument::query()->make([
        'type' => CommercialDocumentType::ServiceOrder,
    ]);

    expect($service->tryEmitForServiceOrder($document))->toBeNull();
});

test('AutoFiscalEmissionService transmite NFS-e quando modo automático', function () {
    $settings = Mockery::mock(FiscalSettingService::class);
    $settings->shouldReceive('autoEmitServiceOrderNfseMode')->andReturn('2');

    $fiscalDocument = FiscalDocument::query()->make([
        'type' => FiscalDocumentType::Nfse,
        'status' => 'authorized',
        'total' => 100,
    ]);

    $documentService = Mockery::mock(FiscalDocumentService::class);
    $documentService->shouldReceive('emitFromOrigin')
        ->once()
        ->with(Mockery::type(CommercialDocument::class), FiscalDocumentType::Nfse)
        ->andReturn($fiscalDocument);

    $service = Mockery::mock(AutoFiscalEmissionService::class, [
        $settings,
        Mockery::mock(FiscalBillingService::class),
        $documentService,
    ])->makePartial();

    $service->shouldAllowMockingProtectedMethods();
    $service->shouldReceive('hasActiveFiscalDocument')->andReturn(false);

    $document = CommercialDocument::query()->make([
        'type' => CommercialDocumentType::ServiceOrder,
    ]);

    $result = $service->tryEmitForServiceOrder($document);

    expect($result)->not->toBeNull()
        ->and($result->status)->toBe('authorized');
});
