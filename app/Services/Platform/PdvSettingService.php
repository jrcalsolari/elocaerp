<?php

namespace App\Services\Platform;

use App\Models\ChartOfAccount;
use App\Models\Partner;
use App\Services\Organization\TenantSettingService;

class PdvSettingService
{
    public const DEFAULT_CONSUMER_PARTNER_ID = 'pdv.default_consumer_partner_id';

    public const SALE_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.sale_id';

    public const SALE_RETURN_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.sale_return_id';

    public const OPENING_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.opening_id';

    public const SUPPLY_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.supply_id';

    public const WITHDRAWAL_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.withdrawal_id';

    public const SURPLUS_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.surplus_id';

    public const SHORTAGE_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.shortage_id';

    public const CLOSING_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.closing_id';

    /** @deprecated Mantido para leitura de tenants antigos */
    public const CASH_ADJUSTMENT_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.cash_adjustment_id';

    /** @deprecated Mantido para leitura de tenants antigos */
    public const CASH_IN_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.cash_in_id';

    /** @deprecated Mantido para leitura de tenants antigos */
    public const CASH_OUT_CHART_OF_ACCOUNT_ID = 'pdv.chart_of_account.cash_out_id';

    public const COST_CENTER_ID = 'pdv.cost_center_id';

    public const DEFAULT_SALES_CHANNEL_ID = 'pdv.default_sales_channel_id';

    public const DEFAULT_SCALE_ID = 'pdv.default_scale_id';

    public const AUTO_POST_OPENING_TO_FINANCIAL = 'pdv.auto_post_opening_to_financial';

    public const REQUIRE_SALESPERSON = 'pdv.require_salesperson';

    public const REQUIRE_PARTNER = 'pdv.require_partner';

    public const EMIT_NFCE_MODE = 'pdv.emit_nfce_mode';

    public const RECEIPT_FOOTER_TEXT = 'pdv.receipt_footer_text';

    public function __construct(
        private readonly TenantSettingService $tenantSettings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $legacyCashAdjustment = $this->tenantSettings->get(self::CASH_ADJUSTMENT_CHART_OF_ACCOUNT_ID);
        $legacyCashIn = $this->tenantSettings->get(self::CASH_IN_CHART_OF_ACCOUNT_ID) ?? $legacyCashAdjustment;
        $legacyCashOut = $this->tenantSettings->get(self::CASH_OUT_CHART_OF_ACCOUNT_ID) ?? $legacyCashAdjustment;

        return [
            'default_consumer_partner_id' => $this->tenantSettings->get(self::DEFAULT_CONSUMER_PARTNER_ID),
            'sale_chart_of_account_id' => $this->tenantSettings->get(self::SALE_CHART_OF_ACCOUNT_ID),
            'sale_return_chart_of_account_id' => $this->tenantSettings->get(self::SALE_RETURN_CHART_OF_ACCOUNT_ID),
            'opening_chart_of_account_id' => $this->tenantSettings->get(self::OPENING_CHART_OF_ACCOUNT_ID) ?? $legacyCashIn,
            'supply_chart_of_account_id' => $this->tenantSettings->get(self::SUPPLY_CHART_OF_ACCOUNT_ID) ?? $legacyCashIn,
            'withdrawal_chart_of_account_id' => $this->tenantSettings->get(self::WITHDRAWAL_CHART_OF_ACCOUNT_ID) ?? $legacyCashOut,
            'surplus_chart_of_account_id' => $this->tenantSettings->get(self::SURPLUS_CHART_OF_ACCOUNT_ID) ?? $legacyCashIn,
            'shortage_chart_of_account_id' => $this->tenantSettings->get(self::SHORTAGE_CHART_OF_ACCOUNT_ID) ?? $legacyCashOut,
            'closing_chart_of_account_id' => $this->tenantSettings->get(self::CLOSING_CHART_OF_ACCOUNT_ID) ?? $legacyCashOut,
            'cost_center_id' => $this->tenantSettings->get(self::COST_CENTER_ID),
            'default_sales_channel_id' => $this->tenantSettings->get(self::DEFAULT_SALES_CHANNEL_ID),
            'default_scale_id' => $this->tenantSettings->get(self::DEFAULT_SCALE_ID),
            'auto_post_opening_to_financial' => (bool) $this->tenantSettings->get(self::AUTO_POST_OPENING_TO_FINANCIAL, false),
            'require_salesperson' => (bool) $this->tenantSettings->get(self::REQUIRE_SALESPERSON, false),
            'require_partner' => (bool) $this->tenantSettings->get(self::REQUIRE_PARTNER, false),
            'emit_nfce_mode' => (string) ($this->tenantSettings->get(self::EMIT_NFCE_MODE) ?? '0'),
            'receipt_footer_text' => (string) ($this->tenantSettings->get(self::RECEIPT_FOOTER_TEXT) ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function sync(array $data): void
    {
        $this->tenantSettings->set(self::DEFAULT_CONSUMER_PARTNER_ID, $data['default_consumer_partner_id'] ?? null);
        $this->tenantSettings->set(self::SALE_CHART_OF_ACCOUNT_ID, $data['sale_chart_of_account_id'] ?? null);
        $this->tenantSettings->set(self::SALE_RETURN_CHART_OF_ACCOUNT_ID, $data['sale_return_chart_of_account_id'] ?? null);
        $this->tenantSettings->set(self::OPENING_CHART_OF_ACCOUNT_ID, $data['opening_chart_of_account_id'] ?? null);
        $this->tenantSettings->set(self::SUPPLY_CHART_OF_ACCOUNT_ID, $data['supply_chart_of_account_id'] ?? null);
        $this->tenantSettings->set(self::WITHDRAWAL_CHART_OF_ACCOUNT_ID, $data['withdrawal_chart_of_account_id'] ?? null);
        $this->tenantSettings->set(self::SURPLUS_CHART_OF_ACCOUNT_ID, $data['surplus_chart_of_account_id'] ?? null);
        $this->tenantSettings->set(self::SHORTAGE_CHART_OF_ACCOUNT_ID, $data['shortage_chart_of_account_id'] ?? null);
        $this->tenantSettings->set(self::CLOSING_CHART_OF_ACCOUNT_ID, $data['closing_chart_of_account_id'] ?? null);
        $this->tenantSettings->set(self::COST_CENTER_ID, $data['cost_center_id'] ?? null);
        $this->tenantSettings->set(self::DEFAULT_SALES_CHANNEL_ID, $data['default_sales_channel_id'] ?? null);
        $this->tenantSettings->set(self::DEFAULT_SCALE_ID, $data['default_scale_id'] ?? null);
        $this->tenantSettings->set(self::AUTO_POST_OPENING_TO_FINANCIAL, (bool) ($data['auto_post_opening_to_financial'] ?? false));
        $this->tenantSettings->set(self::REQUIRE_SALESPERSON, (bool) ($data['require_salesperson'] ?? false));
        $this->tenantSettings->set(self::REQUIRE_PARTNER, (bool) ($data['require_partner'] ?? false));
        $this->tenantSettings->set(self::EMIT_NFCE_MODE, (string) ($data['emit_nfce_mode'] ?? '0'));
        $this->tenantSettings->set(self::RECEIPT_FOOTER_TEXT, (string) ($data['receipt_footer_text'] ?? ''));
    }

    public function defaultConsumerPartner(): ?Partner
    {
        $configuredId = $this->tenantSettings->get(self::DEFAULT_CONSUMER_PARTNER_ID);

        if ($configuredId) {
            $partner = Partner::query()
                ->where('id', $configuredId)
                ->where('is_client', true)
                ->first();

            if ($partner) {
                return $partner;
            }
        }

        return Partner::query()
            ->where('is_client', true)
            ->whereIn('name', ['AO CONSUMIDOR', 'Consumidor Final'])
            ->first();
    }

    public function saleChartOfAccountId(): ?string
    {
        return $this->resolveChartOfAccountId(self::SALE_CHART_OF_ACCOUNT_ID, 'Vendas de produtos', 'Receita de vendas');
    }

    public function saleReturnChartOfAccountId(): ?string
    {
        return $this->resolveChartOfAccountId(self::SALE_RETURN_CHART_OF_ACCOUNT_ID, 'Devolução de vendas');
    }

    public function chartOfAccountIdForCashMovement(string $movementType): ?string
    {
        return match ($movementType) {
            'opening' => $this->openingChartOfAccountId(),
            'supply' => $this->supplyChartOfAccountId(),
            'withdrawal' => $this->withdrawalChartOfAccountId(),
            'surplus' => $this->surplusChartOfAccountId(),
            'shortage' => $this->shortageChartOfAccountId(),
            'close' => $this->closingChartOfAccountId(),
            default => null,
        };
    }

    public function openingChartOfAccountId(): ?string
    {
        return $this->resolveMovementChartOfAccountId(
            self::OPENING_CHART_OF_ACCOUNT_ID,
            true,
            'Abertura de caixa',
        );
    }

    public function supplyChartOfAccountId(): ?string
    {
        return $this->resolveMovementChartOfAccountId(
            self::SUPPLY_CHART_OF_ACCOUNT_ID,
            true,
            'Suprimento de caixa',
            'Reforço de caixa',
        );
    }

    public function withdrawalChartOfAccountId(): ?string
    {
        return $this->resolveMovementChartOfAccountId(
            self::WITHDRAWAL_CHART_OF_ACCOUNT_ID,
            false,
            'Sangria de caixa',
            'Retirada de caixa',
        );
    }

    public function surplusChartOfAccountId(): ?string
    {
        return $this->resolveMovementChartOfAccountId(
            self::SURPLUS_CHART_OF_ACCOUNT_ID,
            true,
            'Sobra de caixa',
        );
    }

    public function shortageChartOfAccountId(): ?string
    {
        return $this->resolveMovementChartOfAccountId(
            self::SHORTAGE_CHART_OF_ACCOUNT_ID,
            false,
            'Falta de caixa',
            'Quebra de caixa',
        );
    }

    public function closingChartOfAccountId(): ?string
    {
        return $this->resolveMovementChartOfAccountId(
            self::CLOSING_CHART_OF_ACCOUNT_ID,
            false,
            'Fechamento de caixa',
        );
    }

    public function costCenterId(): ?string
    {
        $id = $this->tenantSettings->get(self::COST_CENTER_ID);

        return filled($id) ? (string) $id : null;
    }

    private function resolveMovementChartOfAccountId(string $settingKey, bool $isInflow, string ...$fallbackNames): ?string
    {
        $resolved = $this->resolveChartOfAccountId($settingKey, ...$fallbackNames);

        if ($resolved) {
            return $resolved;
        }

        $directionalKey = $isInflow
            ? self::CASH_IN_CHART_OF_ACCOUNT_ID
            : self::CASH_OUT_CHART_OF_ACCOUNT_ID;

        $directionalNames = $isInflow
            ? ['Suprimento de caixa', 'Ajuste de caixa']
            : ['Sangria de caixa', 'Ajuste de caixa'];

        $resolved = $this->resolveChartOfAccountId($directionalKey, ...$directionalNames);

        if ($resolved) {
            return $resolved;
        }

        return $this->resolveChartOfAccountId(self::CASH_ADJUSTMENT_CHART_OF_ACCOUNT_ID, 'Ajuste de caixa');
    }

    private function resolveChartOfAccountId(string $settingKey, string ...$fallbackNames): ?string
    {
        $configuredId = $this->tenantSettings->get($settingKey);

        if ($configuredId && ChartOfAccount::query()->whereKey($configuredId)->exists()) {
            return (string) $configuredId;
        }

        foreach ($fallbackNames as $name) {
            $account = ChartOfAccount::query()->where('name', $name)->value('id');

            if ($account) {
                return (string) $account;
            }
        }

        return null;
    }
}
