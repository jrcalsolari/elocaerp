<?php

namespace App\Support\Onboarding;

final class CompanyModuleCatalog
{
    public const ONBOARDING_STATUS = 'company.onboarding.status';

    public const ONBOARDING_STEP = 'company.onboarding.step';

    public const ONBOARDING_PROMO_INDEX = 'company.onboarding.promo_index';

    public const COMPANY_MODULES = 'company.modules';

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const MODULE_SALES = 'sales';

    public const MODULE_RENTALS = 'rentals';

    public const MODULE_PURCHASES = 'purchases';

    public const MODULE_STOCK = 'stock';

    public const MODULE_FINANCIAL = 'financial';

    public const MODULE_NFE = 'nfe';

    public const MODULE_NFCE = 'nfce';

    public const MODULE_NFSE = 'nfse';

    public const MODULE_TICKETS = 'tickets';

    public const MODULE_SERVICE_ORDERS = 'service_orders';

    public const MODULE_FIELD = 'field';

    /**
     * @return list<string>
     */
    public static function allModuleKeys(): array
    {
        return [
            self::MODULE_SALES,
            self::MODULE_RENTALS,
            self::MODULE_PURCHASES,
            self::MODULE_STOCK,
            self::MODULE_FINANCIAL,
            self::MODULE_NFE,
            self::MODULE_NFCE,
            self::MODULE_NFSE,
            self::MODULE_TICKETS,
            self::MODULE_SERVICE_ORDERS,
            self::MODULE_FIELD,
        ];
    }

    /**
     * @return list<array{key: string, label: string, description: string, group?: string, children?: list<array{key: string, label: string}>}>
     */
    public static function intentCards(): array
    {
        return [
            [
                'key' => self::MODULE_SALES,
                'label' => 'Vender',
                'description' => 'Orçamentos, vendas, devoluções e PDV.',
            ],
            [
                'key' => self::MODULE_RENTALS,
                'label' => 'Locar equipamentos',
                'description' => 'Locações, disponibilidade, reservas, envios, retornos e vistorias.',
            ],
            [
                'key' => self::MODULE_PURCHASES,
                'label' => 'Comprar e controlar estoque',
                'description' => 'Cotações de compra, pedidos de compra e posição de estoque.',
            ],
            [
                'key' => self::MODULE_FINANCIAL,
                'label' => 'Cuidar do dinheiro',
                'description' => 'Contas a receber e pagar, baixas, fluxo de caixa e DRE.',
            ],
            [
                'key' => 'fiscal',
                'label' => 'Emitir notas fiscais',
                'description' => 'NF-e, NFC-e e NFS-e conforme o que sua empresa precisa.',
                'children' => [
                    ['key' => self::MODULE_NFE, 'label' => 'NF-e (produtos)'],
                    ['key' => self::MODULE_NFCE, 'label' => 'NFC-e (cupom)'],
                    ['key' => self::MODULE_NFSE, 'label' => 'NFS-e (serviços)'],
                ],
            ],
            [
                'key' => 'support',
                'label' => 'Atender clientes',
                'description' => 'Chamados, ordens de serviço e equipes em campo.',
                'children' => [
                    ['key' => self::MODULE_TICKETS, 'label' => 'Chamados'],
                    ['key' => self::MODULE_SERVICE_ORDERS, 'label' => 'Ordens de serviço'],
                    ['key' => self::MODULE_FIELD, 'label' => 'Serviços de campo'],
                ],
            ],
        ];
    }

    /**
     * @param  list<string>  $enabled
     * @return list<string>
     */
    public static function expandEnabledModules(array $enabled): array
    {
        $set = array_fill_keys($enabled, true);

        if (
            isset($set[self::MODULE_SALES])
            || isset($set[self::MODULE_RENTALS])
            || isset($set[self::MODULE_PURCHASES])
        ) {
            $set[self::MODULE_STOCK] = true;
        }

        return array_values(array_intersect(self::allModuleKeys(), array_keys($set)));
    }

    /**
     * @param  list<string>|null  $enabled  null = sem restrição (empresas legadas)
     */
    public static function isRouteAllowed(?string $routeName, ?array $enabled): bool
    {
        if ($routeName === null || $routeName === '') {
            return true;
        }

        if ($enabled === null) {
            return true;
        }

        if (in_array($routeName, self::alwaysAllowedRoutes(), true)) {
            return true;
        }

        $required = self::modulesRequiredForRoute($routeName);

        if ($required === []) {
            return true;
        }

        $expanded = array_fill_keys(self::expandEnabledModules($enabled), true);

        foreach ($required as $module) {
            if (isset($expanded[$module])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rotas liberadas mesmo quando o prefixo exigiria módulo (ex.: link direto de notificação).
     *
     * @return list<string>
     */
    public static function alwaysAllowedRoutes(): array
    {
        return [
            'operation.tickets.show',
        ];
    }

    /**
     * Prefixo de rota → módulos que liberam a tela (basta um). Ordem importa: o primeiro prefixo que casar vence,
     * por isso regras específicas (ex.: `fiscal.contracts.`) vêm antes das genéricas (`fiscal.`).
     * Rotas sem regra (cadastros base, configurações gerais, IA) ficam sempre visíveis.
     *
     * Fonte única: compartilhada com o front via `companyModules.routeRules` (HandleInertiaRequests).
     *
     * @return array<string, list<string>>
     */
    public static function routeRules(): array
    {
        return [
            // Cadastros e configurações específicas de um módulo
            'partners.carriers.' => [self::MODULE_SALES, self::MODULE_RENTALS, self::MODULE_NFE],
            'partners.representatives.' => [self::MODULE_SALES, self::MODULE_RENTALS],
            'products.equipments.' => [self::MODULE_RENTALS, self::MODULE_SERVICE_ORDERS, self::MODULE_FIELD],
            'products.assets.' => [self::MODULE_RENTALS, self::MODULE_SERVICE_ORDERS, self::MODULE_FIELD],
            'settings.sla-policies.' => [self::MODULE_TICKETS],
            'settings.pdv-' => [self::MODULE_SALES],
            'settings.sales-channels.' => [self::MODULE_SALES, self::MODULE_RENTALS],
            'settings.warehouses.' => [self::MODULE_STOCK],
            'settings.chart-of-accounts.' => [self::MODULE_FINANCIAL],
            'settings.cost-centers.' => [self::MODULE_FINANCIAL],
            'settings.financial-accounts.' => [self::MODULE_FINANCIAL],
            'commercial.price-tables.' => [self::MODULE_SALES, self::MODULE_RENTALS],

            // Comercial
            'commercial.quotations.' => [self::MODULE_SALES, self::MODULE_RENTALS],
            'commercial.rentals.' => [self::MODULE_RENTALS],
            'availability.' => [self::MODULE_RENTALS],
            'operation.sales.' => [self::MODULE_SALES],
            'operation.returns.' => [self::MODULE_SALES],
            'platform.pdv.' => [self::MODULE_SALES],

            // Operação
            'operation.commitments.' => [self::MODULE_RENTALS],
            'operation.shipments.' => [self::MODULE_RENTALS],
            'operation.rental-returns.' => [self::MODULE_RENTALS],
            'operation.inspections.' => [self::MODULE_RENTALS],
            'operation.service-orders.' => [self::MODULE_SERVICE_ORDERS],
            'operation.purchase-quotes.' => [self::MODULE_PURCHASES],
            'operation.purchases.' => [self::MODULE_PURCHASES],
            'operation.tickets.' => [self::MODULE_TICKETS],
            'stock.' => [self::MODULE_STOCK],
            'services.' => [self::MODULE_SERVICE_ORDERS, self::MODULE_RENTALS, self::MODULE_TICKETS, self::MODULE_FIELD],
            'field.' => [self::MODULE_FIELD],

            // Financeiro
            'financial.' => [self::MODULE_FINANCIAL],
            'platform.bank-reconciliation.' => [self::MODULE_FINANCIAL],

            // Fiscal: contratos e faturamento de locação pertencem a Locações, não às notas
            'fiscal.contracts.' => [self::MODULE_RENTALS],
            'fiscal.contract-templates.' => [self::MODULE_RENTALS],
            'fiscal.billing.' => [self::MODULE_RENTALS],
            'fiscal.service-activities.' => [self::MODULE_NFSE],
            'fiscal.' => [self::MODULE_NFE, self::MODULE_NFCE, self::MODULE_NFSE],

            // Plataforma
            'platform.report-hub.' => [self::MODULE_SALES, self::MODULE_RENTALS, self::MODULE_FINANCIAL],
            'platform.webhooks.' => [self::MODULE_SALES, self::MODULE_RENTALS, self::MODULE_FINANCIAL],
        ];
    }

    /**
     * Lista vazia = rota sem dependência de módulo (sempre visível).
     *
     * @return list<string>
     */
    public static function modulesRequiredForRoute(string $routeName): array
    {
        foreach (self::routeRules() as $prefix => $modules) {
            if (str_starts_with($routeName, $prefix)) {
                return $modules;
            }
        }

        return [];
    }

    /**
     * @param  list<string>|null  $enabled  null = sem restrição
     * @param  list<string>  $modules
     */
    public static function anyModuleEnabled(?array $enabled, array $modules): bool
    {
        if ($enabled === null) {
            return true;
        }

        return array_intersect(self::expandEnabledModules($enabled), $modules) !== [];
    }

    /**
     * @param  list<string>  $modules
     */
    public static function needsWarehouse(array $modules): bool
    {
        $expanded = self::expandEnabledModules($modules);

        return count(array_intersect($expanded, [
            self::MODULE_SALES,
            self::MODULE_RENTALS,
            self::MODULE_PURCHASES,
            self::MODULE_STOCK,
        ])) > 0;
    }

    /**
     * @param  list<string>  $modules
     */
    public static function needsFiscalSetup(array $modules): bool
    {
        return count(array_intersect($modules, [
            self::MODULE_NFE,
            self::MODULE_NFCE,
            self::MODULE_NFSE,
        ])) > 0;
    }

    /**
     * @param  list<string>  $modules
     */
    public static function needsFinancialBootstrap(array $modules): bool
    {
        $expanded = self::expandEnabledModules($modules);

        return count(array_intersect($expanded, [
            self::MODULE_SALES,
            self::MODULE_RENTALS,
            self::MODULE_FINANCIAL,
        ])) > 0;
    }

    /**
     * @return list<string>
     */
    public static function fiscalDocumentModules(array $modules): array
    {
        return array_values(array_intersect($modules, [
            self::MODULE_NFE,
            self::MODULE_NFCE,
            self::MODULE_NFSE,
        ]));
    }
}
