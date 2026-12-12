<?php

use App\Services\Fiscal\FiscalSettingService;
use App\Services\Organization\TenantSettingService;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

test('FiscalSettingService persiste modos de emissão automática', function () {
    withTenant(function () {
        $service = app(FiscalSettingService::class);

        $service->sync([
            'auto_emit_sale_nfe_mode' => '2',
            'auto_emit_service_order_nfse_mode' => '1',
        ]);

        expect($service->autoEmitSaleNfeMode())->toBe('2')
            ->and($service->autoEmitServiceOrderNfseMode())->toBe('1');

        $tenantSettings = app(TenantSettingService::class);
        expect($tenantSettings->get(FiscalSettingService::AUTO_EMIT_SALE_NFE_MODE))->toBe('2')
            ->and($tenantSettings->get(FiscalSettingService::AUTO_EMIT_SERVICE_ORDER_NFSE_MODE))->toBe('1');
    });
});

test('FiscalSettingService normaliza modos inválidos para desabilitado', function () {
    withTenant(function () {
        $service = app(FiscalSettingService::class);

        $service->sync([
            'auto_emit_sale_nfe_mode' => 'invalid',
            'auto_emit_service_order_nfse_mode' => '9',
        ]);

        expect($service->autoEmitSaleNfeMode())->toBe('0')
            ->and($service->autoEmitServiceOrderNfseMode())->toBe('0');
    });
});
