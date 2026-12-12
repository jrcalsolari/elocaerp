<?php

namespace App\Services\Cockpit;

use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModules;

/**
 * Decide quais widgets, gráficos e drill-downs do cockpit a empresa pode ver, conforme os módulos
 * escolhidos no onboarding. Chave sem regra = sempre visível (a aba em si já é filtrada no
 * {@see CockpitTabRegistry}); empresa legada sem restrição vê tudo.
 */
class CockpitModuleGate
{
    private const SALES = CompanyModuleCatalog::MODULE_SALES;

    private const RENTALS = CompanyModuleCatalog::MODULE_RENTALS;

    private const PURCHASES = CompanyModuleCatalog::MODULE_PURCHASES;

    private const STOCK = CompanyModuleCatalog::MODULE_STOCK;

    private const FINANCIAL = CompanyModuleCatalog::MODULE_FINANCIAL;

    private const TICKETS = CompanyModuleCatalog::MODULE_TICKETS;

    private const SERVICE_ORDERS = CompanyModuleCatalog::MODULE_SERVICE_ORDERS;

    private const FIELD = CompanyModuleCatalog::MODULE_FIELD;

    private const FISCAL = [CompanyModuleCatalog::MODULE_NFE, CompanyModuleCatalog::MODULE_NFCE, CompanyModuleCatalog::MODULE_NFSE];

    /**
     * Chave exata → módulos (basta um). Vence sobre os prefixos.
     *
     * @var array<string, list<string>>
     */
    private const KEY_MODULES = [
        'partners_count' => [],
        'products_count' => [],
        'receivable_issued' => [self::FINANCIAL],
        'receivable_today' => [self::FINANCIAL],
        'payable_today' => [self::FINANCIAL],
        'cashflow' => [self::FINANCIAL],
        'cashflow_14d' => [self::FINANCIAL],
        'today_pie' => [self::FINANCIAL],
        'general_overdue_receivable_pct' => [self::FINANCIAL],
        'active_rentals' => [self::RENTALS],
        'rentals_monthly' => [self::RENTALS],
        'general_top_products_rentals' => [self::RENTALS],
        'open_shipments' => [self::RENTALS],
        'open_returns' => [self::RENTALS],
        'pending_inspections' => [self::RENTALS],
        'billing_pending' => [self::RENTALS],
        'billing_due_month' => [self::RENTALS],
        'general_sales_6m' => [self::SALES],
        'general_top_products_sales' => [self::SALES],
        'top_selling_products' => [self::SALES],
        'sale_returns' => [self::SALES],
        'general_os_6m' => [self::SERVICE_ORDERS],
        'general_tickets_14d' => [self::TICKETS],
        'open_quotations' => [self::SALES, self::RENTALS],
        'open_proposals' => [self::SALES, self::RENTALS],
        'open_negotiations' => [self::SALES, self::RENTALS],
        'quotations_stale' => [self::SALES, self::RENTALS],
    ];

    /**
     * Prefixo da chave → módulos (basta um). O primeiro que casar vence.
     *
     * @var array<string, list<string>>
     */
    private const PREFIX_MODULES = [
        'receivable_' => [self::FINANCIAL],
        'payable_' => [self::FINANCIAL],
        'financial_' => [self::FINANCIAL],
        'rentals_' => [self::RENTALS],
        'operation_' => [self::RENTALS],
        'assets_' => [self::RENTALS, self::SERVICE_ORDERS, self::FIELD],
        'sales_' => [self::SALES],
        'sale_' => [self::SALES],
        'commercial_' => [self::SALES, self::RENTALS],
        'purchase_' => [self::PURCHASES],
        'purchases_' => [self::PURCHASES],
        'stock_' => [self::STOCK],
        'fiscal_' => self::FISCAL,
        'tickets_' => [self::TICKETS],
        'os_' => [self::SERVICE_ORDERS],
        'field_' => [self::FIELD],
    ];

    /**
     * Trechos que exigem um módulo adicional, cumulativo com a regra principal
     * (ex.: `rentals_cost_center` exige locação E financeiro).
     *
     * @var array<string, list<string>>
     */
    private const DIMENSION_MODULES = [
        'cost_center' => [self::FINANCIAL],
        'chart_account' => [self::FINANCIAL],
    ];

    public function allows(?string $key): bool
    {
        if ($key === null || $key === '') {
            return true;
        }

        foreach ($this->requirements($key) as $modules) {
            if (! CompanyModules::has($modules)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Remove do payload de uma aba os widgets e gráficos de módulos não contratados.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function filterTabPayload(array $payload): array
    {
        if (CompanyModules::enabled() === null) {
            return $payload;
        }

        $payload['widgets'] = array_values(array_filter(
            $payload['widgets'] ?? [],
            fn (array $widget) => $this->allows($widget['key'] ?? null) && $this->allows($widget['drilldownScope'] ?? null),
        ));

        $payload['charts'] = array_values(array_filter(
            $payload['charts'] ?? [],
            fn (array $chart) => $this->allows($chart['id'] ?? null),
        ));

        return $payload;
    }

    /**
     * Grupos de módulos exigidos pela chave; cada grupo precisa de ao menos um módulo ativo.
     *
     * @return list<list<string>>
     */
    private function requirements(string $key): array
    {
        $groups = [];
        $primary = self::KEY_MODULES[$key] ?? $this->prefixModules($key);

        if ($primary !== []) {
            $groups[] = $primary;
        }

        foreach (self::DIMENSION_MODULES as $fragment => $modules) {
            if (str_contains($key, $fragment)) {
                $groups[] = $modules;
            }
        }

        return $groups;
    }

    /**
     * @return list<string>
     */
    private function prefixModules(string $key): array
    {
        foreach (self::PREFIX_MODULES as $prefix => $modules) {
            if (str_starts_with($key, $prefix)) {
                return $modules;
            }
        }

        return [];
    }
}
