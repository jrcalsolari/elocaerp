<?php

namespace App\Services\Fiscal;

use App\Services\Organization\TenantSettingService;

class FiscalSettingService
{
    public const AUTO_EMIT_SALE_NFE_MODE = 'fiscal.auto_emit_sale_nfe_mode';

    public const AUTO_EMIT_SERVICE_ORDER_NFSE_MODE = 'fiscal.auto_emit_service_order_nfse_mode';

    public function __construct(
        private readonly TenantSettingService $tenantSettings,
    ) {}

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return [
            'auto_emit_sale_nfe_mode' => $this->autoEmitSaleNfeMode(),
            'auto_emit_service_order_nfse_mode' => $this->autoEmitServiceOrderNfseMode(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function sync(array $data): void
    {
        $this->tenantSettings->set(
            self::AUTO_EMIT_SALE_NFE_MODE,
            $this->normalizeMode($data['auto_emit_sale_nfe_mode'] ?? '0'),
        );
        $this->tenantSettings->set(
            self::AUTO_EMIT_SERVICE_ORDER_NFSE_MODE,
            $this->normalizeMode($data['auto_emit_service_order_nfse_mode'] ?? '0'),
        );
    }

    public function autoEmitSaleNfeMode(): string
    {
        return $this->normalizeMode($this->tenantSettings->get(self::AUTO_EMIT_SALE_NFE_MODE));
    }

    public function autoEmitServiceOrderNfseMode(): string
    {
        return $this->normalizeMode($this->tenantSettings->get(self::AUTO_EMIT_SERVICE_ORDER_NFSE_MODE));
    }

    private function normalizeMode(mixed $mode): string
    {
        $value = (string) ($mode ?? '0');

        return in_array($value, ['0', '1', '2'], true) ? $value : '0';
    }
}
