<?php

namespace App\Ai\Catalog\Entities;

use App\Ai\Agents\ScreenCopilotAgent;
use App\Http\Requests\Settings\StoreChartOfAccountRequest;
use App\Http\Requests\Settings\StoreCostCenterRequest;
use App\Http\Requests\Settings\StoreFinancialAccountRequest;
use App\Http\Requests\Settings\StorePaymentMethodRequest;
use App\Http\Requests\Settings\StoreProductUnitRequest;
use App\Http\Requests\Settings\StoreWarehouseRequest;
use App\Http\Requests\Settings\UpdateChartOfAccountRequest;
use App\Http\Requests\Settings\UpdateCostCenterRequest;
use App\Http\Requests\Settings\UpdateFinancialAccountRequest;
use App\Http\Requests\Settings\UpdatePaymentMethodRequest;
use App\Http\Requests\Settings\UpdateProductUnitRequest;
use App\Http\Requests\Settings\UpdateWarehouseRequest;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use App\Models\ProductUnit;
use App\Models\Warehouse;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Tql\ChartOfAccountTqlFields;
use App\Support\Tql\FinancialAccountTqlFields;
use App\Support\Tql\PaymentMethodTqlFields;
use App\Support\Tql\WarehouseTqlFields;
use InvalidArgumentException;

/**
 * Catálogo das entidades atendidas pelo copiloto de tela genérico ({@see ScreenCopilotAgent}).
 * Para colocar uma tela nova no copiloto basta declarar a entidade aqui.
 */
final class EntitySpecCatalog
{
    /** @var array<string, EntityAgentSpec>|null */
    private ?array $specs = null;

    /**
     * @return array<string, EntityAgentSpec>
     */
    public function all(): array
    {
        return $this->specs ??= collect([
            $this->costCenters(),
            $this->productUnits(),
            $this->paymentMethods(),
            $this->financialAccounts(),
            $this->chartOfAccounts(),
            $this->warehouses(),
            ...OrganizationEntitySpecs::all(),
            ...FiscalEntitySpecs::all(),
            ...FieldEntitySpecs::all(),
            ...OperationalEntitySpecs::all(), ...PlatformEntitySpecs::all(),
        ])->keyBy(fn (EntityAgentSpec $spec) => $spec->key)->all();
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /**
     * Tela do catálogo que atende a rota (listagem ou modais create/edit/show da mesma tela).
     */
    public function keyForRoute(?string $route): ?string
    {
        if (! is_string($route) || $route === '') {
            return null;
        }

        foreach ($this->all() as $key => $spec) {
            if ($route === $spec->route || isset($spec->views[$route]) || str_starts_with($route, str_replace('.index', '.', $spec->route))) {
                return $key;
            }
        }

        return null;
    }

    public function get(string $key): EntityAgentSpec
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Entidade sem copiloto genérico: {$key}");
    }

    private function costCenters(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'cost-centers',
            label: 'centros de custo',
            entityLabel: 'centro de custo',
            entityType: 'cost_center',
            route: 'settings.cost-centers.index',
            model: CostCenter::class,
            permissions: [
                'view' => 'settings.cost_centers.view',
                'create' => 'settings.cost_centers.create',
                'update' => 'settings.cost_centers.update',
                'delete' => null,
            ],
            fields: [
                'code' => 'Código único, até 20 caracteres (ex.: ADM, VENDAS)',
                'name' => 'Nome descritivo',
                'active' => 'Ativo (padrão true)',
            ],
            searchColumns: ['code', 'name'],
            listColumns: ['code', 'name', 'active'],
            tqlFields: fn () => AppliesEntityListFilters::lookupFieldDefinitions([['key' => 'code'], ['key' => 'name']]),
            storeRequest: StoreCostCenterRequest::class,
            updateRequest: UpdateCostCenterRequest::class,
            routeParameter: 'costCenter',
            rules: ['Não há exclusão de centro de custo: para desativar, atualize active=false.'],
            description: 'Centros de custo: cadastro, consulta, edição e inativação.',
        );
    }

    private function productUnits(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'product-units',
            label: 'unidades de produto',
            entityLabel: 'unidade de produto',
            entityType: 'product_unit',
            route: 'settings.product-units.index',
            model: ProductUnit::class,
            permissions: [
                'view' => 'settings.product_units.view',
                'create' => 'settings.product_units.create',
                'update' => 'settings.product_units.update',
                'delete' => 'settings.product_units.delete',
            ],
            fields: [
                'code' => 'Sigla única, até 10 caracteres (ex.: UN, KG, CX)',
                'name' => 'Nome da unidade',
                'active' => 'Ativa (padrão true)',
            ],
            searchColumns: ['code', 'name'],
            listColumns: ['code', 'name', 'active'],
            tqlFields: fn () => AppliesEntityListFilters::lookupFieldDefinitions([['key' => 'code'], ['key' => 'name']]),
            storeRequest: StoreProductUnitRequest::class,
            updateRequest: UpdateProductUnitRequest::class,
            routeParameter: 'productUnit',
            description: 'Unidades de medida de produtos: cadastro, consulta, edição e exclusão.',
        );
    }

    private function paymentMethods(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'payment-methods',
            label: 'formas de pagamento',
            entityLabel: 'forma de pagamento',
            entityType: 'payment_method',
            route: 'settings.payment-methods.index',
            model: PaymentMethod::class,
            permissions: [
                'view' => 'settings.payment_methods.view',
                'create' => 'settings.payment_methods.create',
                'update' => 'settings.payment_methods.update',
                'delete' => 'settings.payment_methods.delete',
            ],
            fields: [
                'name' => 'Nome único (ex.: PIX, Boleto 30 dias)',
                'type' => 'cash | pix | card | bank_slip | transfer | other',
                'scope' => 'receivable | payable | both',
                'financial_account_id' => 'Conta financeira vinculada (use LookupRelatedTool)',
                'max_installments' => 'Máximo de parcelas (1–120)',
                'installment_interval_days' => 'Dias entre parcelas',
                'first_installment_offset_days' => 'Dias até a 1ª parcela',
                'bank_fee' => 'Tarifa bancária (R$)',
                'operator_fee_percent' => 'Taxa da operadora (%)',
                'late_fee_percent' => 'Multa por atraso (%)',
                'interest_percent' => 'Juros (%)',
                'auto_confirm' => 'never | always | receivable | payable',
                'available_pdv' => 'Disponível no PDV',
                'generates_bank_slip' => 'Gera boleto',
                'active' => 'Ativa (padrão true)',
            ],
            searchColumns: ['name'],
            listColumns: ['name', 'type', 'scope', 'max_installments', 'active'],
            tqlFields: fn () => PaymentMethodTqlFields::definitions(),
            storeRequest: StorePaymentMethodRequest::class,
            updateRequest: UpdatePaymentMethodRequest::class,
            routeParameter: 'paymentMethod',
            relations: [
                'financial_account_id' => ['model' => FinancialAccount::class, 'search' => ['name'], 'label' => 'conta financeira'],
            ],
            with: ['financialAccount'],
            description: 'Formas de pagamento: tipo, parcelamento, taxas e conta financeira.',
        );
    }

    private function financialAccounts(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'financial-accounts',
            label: 'contas financeiras',
            entityLabel: 'conta financeira',
            entityType: 'financial_account',
            route: 'settings.financial-accounts.index',
            model: FinancialAccount::class,
            permissions: [
                'view' => 'settings.financial_accounts.view',
                'create' => 'settings.financial_accounts.create',
                'update' => 'settings.financial_accounts.update',
                'delete' => 'settings.financial_accounts.delete',
            ],
            fields: [
                'name' => 'Nome único (ex.: Banco do Brasil CC, Caixa da loja)',
                'type' => 'bank | cash | investment',
                'bank_code' => 'Código do banco (ex.: 001)',
                'agency' => 'Agência',
                'agency_digit' => 'Dígito da agência',
                'account_number' => 'Número da conta',
                'account_digit' => 'Dígito da conta',
                'wallet' => 'Carteira de cobrança',
                'convenio' => 'Convênio',
                'beneficiary_code' => 'Código do beneficiário',
                'cnab_layout' => '240 | 400',
                'cnab_enabled' => 'Cobrança CNAB habilitada',
                'active' => 'Ativa (padrão true)',
            ],
            searchColumns: ['name', 'bank_code', 'agency', 'account_number'],
            listColumns: ['name', 'type', 'bank_code', 'agency', 'account_number', 'active'],
            tqlFields: fn () => FinancialAccountTqlFields::definitions(),
            storeRequest: StoreFinancialAccountRequest::class,
            updateRequest: UpdateFinancialAccountRequest::class,
            routeParameter: 'financialAccount',
            rules: ['Dados bancários e CNAB são opcionais; preencha só o que o usuário informar.'],
            description: 'Contas financeiras (bancos, caixa, investimentos) e dados de cobrança CNAB.',
        );
    }

    private function chartOfAccounts(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'chart-of-accounts',
            label: 'plano de contas',
            entityLabel: 'conta contábil',
            entityType: 'chart_of_account',
            route: 'settings.chart-of-accounts.index',
            model: ChartOfAccount::class,
            permissions: [
                'view' => 'settings.chart_of_accounts.view',
                'create' => 'settings.chart_of_accounts.create',
                'update' => 'settings.chart_of_accounts.update',
                'delete' => 'settings.chart_of_accounts.delete',
            ],
            fields: [
                'code' => 'Código único hierárquico (ex.: 3.1.01)',
                'name' => 'Nome da conta',
                'type' => 'asset | liability | equity | revenue | expense',
                'dre_group' => 'Grupo da DRE',
                'parent_id' => 'Conta pai (use LookupRelatedTool pelo código ou nome)',
                'active' => 'Ativa (padrão true)',
            ],
            searchColumns: ['code', 'name'],
            listColumns: ['code', 'name', 'type', 'dre_group', 'active'],
            tqlFields: fn () => ChartOfAccountTqlFields::definitions(),
            storeRequest: StoreChartOfAccountRequest::class,
            updateRequest: UpdateChartOfAccountRequest::class,
            routeParameter: 'chartOfAccount',
            displayColumn: 'name',
            relations: [
                'parent_id' => ['model' => ChartOfAccount::class, 'search' => ['code', 'name'], 'label' => 'conta pai'],
            ],
            with: ['parent'],
            defaultSort: 'code',
            description: 'Plano de contas contábil usado na DRE e nos títulos financeiros.',
        );
    }

    private function warehouses(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'warehouses',
            label: 'depósitos',
            entityLabel: 'depósito',
            entityType: 'warehouse',
            route: 'settings.warehouses.index',
            model: Warehouse::class,
            permissions: [
                'view' => 'settings.warehouses.view',
                'create' => 'settings.warehouses.create',
                'update' => 'settings.warehouses.update',
                'delete' => 'settings.warehouses.delete',
            ],
            fields: [
                'branch_id' => 'Filial (obrigatória; use LookupRelatedTool)',
                'code' => 'Código único, até 20 caracteres',
                'name' => 'Nome do depósito',
                'active' => 'Ativo (padrão true)',
            ],
            searchColumns: ['code', 'name'],
            listColumns: ['code', 'name', 'active', 'is_field_backpack'],
            tqlFields: fn () => WarehouseTqlFields::definitions(),
            storeRequest: StoreWarehouseRequest::class,
            updateRequest: UpdateWarehouseRequest::class,
            routeParameter: 'warehouse',
            relations: [
                'branch_id' => ['model' => Branch::class, 'search' => ['name', 'trade_name'], 'label' => 'filial'],
            ],
            rules: ['Se houver uma única filial ativa, use-a sem perguntar.', 'Mochilas de técnico de campo são criadas pelo módulo de Serviços de campo, não aqui.'],
            with: ['branch'],
            description: 'Depósitos de estoque por filial.',
            listFilter: true,
        );
    }
}
