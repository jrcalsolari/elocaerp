<?php

namespace App\Services\Authorization;

use App\Authorization\PermissionCatalog;
use App\Models\Role;
use App\Support\Onboarding\CompanyModuleCatalog;
use Spatie\Permission\PermissionRegistrar;

/**
 * Perfis prontos por módulo (Vendas, Locações, Financeiro…) criados para a empresa conforme o que ela usa.
 *
 * - Só cria perfis que ainda não existem: nunca sobrescreve permissões que a empresa ajustou.
 * - Perfis não são de sistema (`is_system=false`): a empresa pode editar, renomear ou excluir.
 * - O acesso total continua sendo o perfil de sistema "Administrador" (TenantRolesSeeder).
 */
class DefaultModuleRolesService
{
    /** Ações de leitura usadas para dar visibilidade de apoio (cadastros, estoque) sem permitir edição. */
    private const READ_ONLY = ['view'];

    /**
     * @return list<array{name: string, label: string, modules: list<string>, grants: array<string, list<string>|null>}>
     *                                                                                                                   `grants`: prefixo de permissão → ações (null = todas as ações do recurso)
     */
    public static function definitions(): array
    {
        $commonSupport = [
            'cockpit' => null,
            'ai' => null,
        ];

        return [
            [
                'name' => 'vendas',
                'label' => 'Vendas',
                'modules' => [CompanyModuleCatalog::MODULE_SALES],
                'grants' => [
                    ...$commonSupport,
                    'commercial.sales' => null,
                    'commercial.quotations' => null,
                    'commercial.negotiations' => null,
                    'commercial.proposals' => null,
                    'commercial.price_tables' => self::READ_ONLY,
                    'operation.returns' => null,
                    'partners.leads' => null,
                    'partners.clients' => null,
                    'products' => self::READ_ONLY,
                    'stock' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'caixa_pdv',
                'label' => 'Caixa (PDV)',
                'modules' => [CompanyModuleCatalog::MODULE_SALES],
                'grants' => [
                    'cockpit' => null,
                    'pdv' => null,
                    'partners.clients' => ['view', 'create', 'update'],
                    'products' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'locacoes',
                'label' => 'Locações',
                'modules' => [CompanyModuleCatalog::MODULE_RENTALS],
                'grants' => [
                    ...$commonSupport,
                    'commercial.rentals' => null,
                    'commercial.quotations' => null,
                    'commercial.price_tables' => self::READ_ONLY,
                    'availability' => null,
                    'operation.commitments' => null,
                    'operation.shipments' => null,
                    'operation.rental_returns' => null,
                    'operation.inspections' => null,
                    'fiscal.contracts' => null,
                    'fiscal.contract_templates' => self::READ_ONLY,
                    'products.equipments' => null,
                    'partners.leads' => null,
                    'partners.clients' => null,
                    'products' => self::READ_ONLY,
                    'stock' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'compras',
                'label' => 'Compras',
                'modules' => [CompanyModuleCatalog::MODULE_PURCHASES],
                'grants' => [
                    ...$commonSupport,
                    'operation.purchases' => null,
                    'operation.purchase_quotes' => null,
                    'partners.suppliers' => null,
                    'products' => null,
                    'stock' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'estoque',
                'label' => 'Estoque',
                'modules' => [CompanyModuleCatalog::MODULE_STOCK],
                'grants' => [
                    ...$commonSupport,
                    'stock' => null,
                    'settings.warehouses' => self::READ_ONLY,
                    'products' => self::READ_ONLY,
                    'products.equipments' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'financeiro',
                'label' => 'Financeiro (pagar e receber)',
                'modules' => [CompanyModuleCatalog::MODULE_FINANCIAL],
                'grants' => [
                    ...$commonSupport,
                    'financial.titles' => null,
                    'financial.settlements' => null,
                    'financial.transfers' => null,
                    'financial.cash_flow' => null,
                    'financial.reports' => null,
                    'financial.boletos' => null,
                    'platform.bank_reconciliation' => null,
                    'settings.chart_of_accounts' => null,
                    'settings.cost_centers' => null,
                    'settings.payment_methods' => null,
                    'settings.financial_accounts' => null,
                    'partners.clients' => self::READ_ONLY,
                    'partners.suppliers' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'contas_receber',
                'label' => 'Contas a receber',
                'modules' => [CompanyModuleCatalog::MODULE_FINANCIAL],
                'grants' => [
                    ...$commonSupport,
                    'financial.receivables' => null,
                    'financial.settlements' => ['view', 'create', 'settle'],
                    'financial.boletos' => null,
                    'settings.payment_methods' => self::READ_ONLY,
                    'settings.financial_accounts' => self::READ_ONLY,
                    'partners.clients' => ['view', 'update'],
                ],
            ],
            [
                'name' => 'contas_pagar',
                'label' => 'Contas a pagar',
                'modules' => [CompanyModuleCatalog::MODULE_FINANCIAL],
                'grants' => [
                    ...$commonSupport,
                    'financial.payables' => null,
                    'financial.settlements' => ['view', 'create', 'settle'],
                    'settings.payment_methods' => self::READ_ONLY,
                    'settings.financial_accounts' => self::READ_ONLY,
                    'settings.chart_of_accounts' => self::READ_ONLY,
                    'settings.cost_centers' => self::READ_ONLY,
                    'partners.suppliers' => ['view', 'update'],
                ],
            ],
            [
                'name' => 'fiscal',
                'label' => 'Fiscal',
                'modules' => [CompanyModuleCatalog::MODULE_NFE, CompanyModuleCatalog::MODULE_NFCE, CompanyModuleCatalog::MODULE_NFSE],
                'grants' => [
                    ...$commonSupport,
                    'fiscal.documents' => null,
                    'fiscal.billing' => null,
                    'fiscal.tax_groups' => null,
                    'fiscal.ncms' => null,
                    'fiscal.operation_natures' => null,
                    'fiscal.service_activities' => null,
                    'fiscal.interstate_rates' => null,
                    'fiscal.simulator' => null,
                    'fiscal.reports' => null,
                    'partners.clients' => self::READ_ONLY,
                    'partners.suppliers' => self::READ_ONLY,
                    'products' => ['view', 'update'],
                ],
            ],
            [
                'name' => 'servicos',
                'label' => 'Serviços (OS)',
                'modules' => [CompanyModuleCatalog::MODULE_SERVICE_ORDERS],
                'grants' => [
                    ...$commonSupport,
                    'operation.service_orders' => null,
                    'services' => null,
                    'partners.clients' => null,
                    'products' => self::READ_ONLY,
                    'products.equipments' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'atendimento',
                'label' => 'Atendimento',
                'modules' => [CompanyModuleCatalog::MODULE_TICKETS],
                'grants' => [
                    ...$commonSupport,
                    'tickets' => null,
                    'settings.sla_policies' => self::READ_ONLY,
                    'partners.clients' => ['view', 'create', 'update'],
                    'products' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'gestor_campo',
                'label' => 'Gestor de campo',
                'modules' => [CompanyModuleCatalog::MODULE_FIELD],
                'grants' => [
                    ...$commonSupport,
                    'field.visits' => null,
                    'field.dispatch' => null,
                    'field.technicians' => null,
                    'field.teams' => null,
                    'field.skills' => null,
                    'field.vehicles' => null,
                    'field.activity_types' => null,
                    'field.form_templates' => null,
                    'field.recurrences' => null,
                    'field.pendings' => null,
                    'field.expenses' => null,
                    'field.catalog' => null,
                    'partners.clients' => self::READ_ONLY,
                    'partners.employees' => self::READ_ONLY,
                ],
            ],
            [
                'name' => 'tecnico_campo',
                'label' => 'Técnico de campo',
                'modules' => [CompanyModuleCatalog::MODULE_FIELD],
                'grants' => [
                    'cockpit' => null,
                    'field.visits' => ['view', 'update', 'transition'],
                    'field.expenses' => ['view', 'create', 'update', 'delete'],
                    'field.pendings' => ['view', 'create', 'update', 'delete'],
                    'field.catalog' => self::READ_ONLY,
                    'field.technicians' => self::READ_ONLY,
                    'field.vehicles' => self::READ_ONLY,
                ],
            ],
        ];
    }

    /**
     * Garante os perfis dos módulos habilitados (null = empresa sem restrição → todos).
     *
     * @param  list<string>|null  $enabledModules
     * @return list<string> nomes dos perfis criados agora
     */
    public function ensureForModules(?array $enabledModules): array
    {
        $allPermissions = PermissionCatalog::allPermissionNames();
        $created = [];

        foreach (self::definitions() as $definition) {
            if (! CompanyModuleCatalog::anyModuleEnabled($enabledModules, $definition['modules'])) {
                continue;
            }

            if (Role::query()->where('name', $definition['name'])->where('guard_name', 'web')->exists()) {
                continue;
            }

            $role = Role::query()->create([
                'name' => $definition['name'],
                'guard_name' => 'web',
                'label' => $definition['label'],
                'is_system' => false,
            ]);

            $role->syncPermissions(self::permissionsFor($definition['grants'], $allPermissions));
            $created[] = $definition['name'];
        }

        if ($created !== []) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $created;
    }

    /**
     * @param  array<string, list<string>|null>  $grants
     * @param  list<string>  $allPermissions
     * @return list<string>
     */
    public static function permissionsFor(array $grants, array $allPermissions): array
    {
        $selected = [];

        foreach ($allPermissions as $permission) {
            $separator = strrpos($permission, '.');

            if ($separator === false) {
                continue;
            }

            $prefix = substr($permission, 0, $separator);
            $action = substr($permission, $separator + 1);

            if (! array_key_exists($prefix, $grants)) {
                continue;
            }

            $actions = $grants[$prefix];

            if ($actions === null || in_array($action, $actions, true)) {
                $selected[] = $permission;
            }
        }

        return array_values(array_unique($selected));
    }
}
