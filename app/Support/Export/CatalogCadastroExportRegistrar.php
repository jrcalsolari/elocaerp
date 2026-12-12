<?php

namespace App\Support\Export;

use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\ContractTemplate;
use App\Models\CustomFieldDefinition;
use App\Models\FinancialAccount;
use App\Models\FiscalInterstateRate;
use App\Models\Ncm;
use App\Models\OperationNature;
use App\Models\PaymentMethod;
use App\Models\PdvRegister;
use App\Models\PdvScale;
use App\Models\PriceTable;
use App\Models\ProductLabel;
use App\Models\ServiceActivity;
use App\Models\TaxGroup;
use App\Models\Warehouse;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\BranchTqlFields;
use App\Support\Tql\ChartOfAccountTqlFields;
use App\Support\Tql\ContractTemplateTqlFields;
use App\Support\Tql\CustomFieldDefinitionTqlFields;
use App\Support\Tql\FinancialAccountTqlFields;
use App\Support\Tql\FiscalInterstateRateTqlFields;
use App\Support\Tql\NcmTqlFields;
use App\Support\Tql\OperationNatureTqlFields;
use App\Support\Tql\PaymentMethodTqlFields;
use App\Support\Tql\PdvRegisterTqlFields;
use App\Support\Tql\PdvScaleTqlFields;
use App\Support\Tql\PriceTableTqlFields;
use App\Support\Tql\ProductLabelTqlFields;
use App\Support\Tql\ServiceActivityTqlFields;
use App\Support\Tql\TaxGroupTqlFields;
use App\Support\Tql\WarehouseTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class CatalogCadastroExportRegistrar
{
    public static function register(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        $registry->register(
            'branches',
            new ConfigurableCatalogExportHandler(
                key: 'branches',
                title: 'Filiais',
                filenamePrefix: 'filiais',
                permission: 'branches.manage',
                modelClass: Branch::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'trade_name', 'label' => 'Nome fantasia'],
                    ['key' => 'document', 'label' => 'Documento'],
                    ['key' => 'email', 'label' => 'E-mail'],
                    ['key' => 'phone', 'label' => 'Telefone'],
                    ['key' => 'is_main', 'label' => 'Matriz'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => BranchTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'trade_name', 'document', 'email'],
            ),
            'branches.export',
        );

        $registry->register(
            'warehouses',
            new ConfigurableCatalogExportHandler(
                key: 'warehouses',
                title: 'Depósitos',
                filenamePrefix: 'depositos',
                permission: 'stock.view',
                modelClass: Warehouse::class,
                columns: [
                    ['key' => 'code', 'label' => 'Código'],
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'branch', 'label' => 'Filial'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => WarehouseTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['code', 'name'],
                queryConfigurator: fn (Builder $query) => $query->with('branch'),
                cellMapper: fn (object $record, string $key) => $key === 'branch'
                    ? (string) ($record->branch?->name ?? '')
                    : '',
            ),
            'settings.warehouses.export',
        );

        $registry->register(
            'chart-of-accounts',
            new ConfigurableCatalogExportHandler(
                key: 'chart-of-accounts',
                title: 'Plano de contas',
                filenamePrefix: 'plano-de-contas',
                permission: 'financial.titles.view',
                modelClass: ChartOfAccount::class,
                columns: [
                    ['key' => 'code', 'label' => 'Código'],
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'type', 'label' => 'Tipo'],
                    ['key' => 'parent', 'label' => 'Conta pai'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => ChartOfAccountTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['code', 'name'],
                queryConfigurator: fn (Builder $query) => $query->with('parent'),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'type' => ChartOfAccountTqlFields::typeLabel($record->type),
                    'parent' => (string) ($record->parent?->name ?? ''),
                    default => '',
                },
            ),
            'settings.chart-of-accounts.export',
        );

        $registry->register(
            'payment-methods',
            new ConfigurableCatalogExportHandler(
                key: 'payment-methods',
                title: 'Formas de pagamento',
                filenamePrefix: 'formas-de-pagamento',
                permission: 'financial.titles.view',
                modelClass: PaymentMethod::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'type', 'label' => 'Tipo'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => PaymentMethodTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name'],
                cellMapper: fn (object $record, string $key) => $key === 'type'
                    ? PaymentMethodTqlFields::typeLabel($record->type)
                    : '',
            ),
            'settings.payment-methods.export',
        );

        $registry->register(
            'financial-accounts',
            new ConfigurableCatalogExportHandler(
                key: 'financial-accounts',
                title: 'Contas financeiras',
                filenamePrefix: 'contas-financeiras',
                permission: 'financial.titles.view',
                modelClass: FinancialAccount::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'type', 'label' => 'Tipo'],
                    ['key' => 'bank_code', 'label' => 'Banco'],
                    ['key' => 'agency', 'label' => 'Agência'],
                    ['key' => 'account_number', 'label' => 'Conta'],
                    ['key' => 'balance', 'label' => 'Saldo'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => FinancialAccountTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'bank_code', 'agency', 'account_number'],
                cellMapper: fn (object $record, string $key) => $key === 'type'
                    ? FinancialAccountTqlFields::typeLabel($record->type)
                    : '',
            ),
            'settings.financial-accounts.export',
        );

        $registry->register(
            'pdv-registers',
            new ConfigurableCatalogExportHandler(
                key: 'pdv-registers',
                title: 'Caixas PDV',
                filenamePrefix: 'caixas-pdv',
                permission: 'pdv.open',
                modelClass: PdvRegister::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'code', 'label' => 'Código'],
                    ['key' => 'branch', 'label' => 'Filial'],
                    ['key' => 'financial_account', 'label' => 'Conta financeira'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => PdvRegisterTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'code'],
                queryConfigurator: fn (Builder $query) => $query->with(['branch', 'financialAccount']),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'branch' => (string) ($record->branch?->name ?? ''),
                    'financial_account' => (string) ($record->financialAccount?->name ?? ''),
                    default => '',
                },
            ),
            'settings.pdv-registers.export',
        );

        $registry->register(
            'pdv-scales',
            new ConfigurableCatalogExportHandler(
                key: 'pdv-scales',
                title: 'Balanças PDV',
                filenamePrefix: 'balancas-pdv',
                permission: 'pdv.open',
                modelClass: PdvScale::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'model', 'label' => 'Modelo'],
                    ['key' => 'protocol', 'label' => 'Protocolo'],
                    ['key' => 'channels_count', 'label' => 'Canais'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => PdvScaleTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'model'],
                queryConfigurator: fn (Builder $query) => $query->withCount('channels'),
                cellMapper: fn (object $record, string $key) => $key === 'channels_count'
                    ? (string) ($record->channels_count ?? 0)
                    : '',
            ),
            'settings.pdv-scales.export',
        );

        $registry->register(
            'statuses',
            new StatusCatalogExportHandler($tql),
            'settings.statuses.export',
        );

        $registry->register(
            'custom-fields',
            new ConfigurableCatalogExportHandler(
                key: 'custom-fields',
                title: 'Campos extras',
                filenamePrefix: 'campos-extras',
                permission: 'partners.view',
                modelClass: CustomFieldDefinition::class,
                columns: [
                    ['key' => 'entity_type', 'label' => 'Entidade'],
                    ['key' => 'scope', 'label' => 'Escopo'],
                    ['key' => 'key', 'label' => 'Chave'],
                    ['key' => 'label', 'label' => 'Rótulo'],
                    ['key' => 'type', 'label' => 'Tipo'],
                    ['key' => 'group', 'label' => 'Grupo'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => CustomFieldDefinitionTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['key', 'label', 'group'],
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'type' => CustomFieldDefinitionTqlFields::typeLabel($record->type),
                    'entity_type', 'scope' => $record->getAttribute($key) instanceof \BackedEnum
                        ? (method_exists($record->getAttribute($key), 'label')
                            ? (string) $record->getAttribute($key)->label()
                            : (string) $record->getAttribute($key)->value)
                        : '',
                    default => '',
                },
            ),
            'settings.custom-fields.export',
        );

        $registry->register(
            'product-labels',
            new ConfigurableCatalogExportHandler(
                key: 'product-labels',
                title: 'Etiquetas de produto',
                filenamePrefix: 'etiquetas',
                permission: 'products.view',
                modelClass: ProductLabel::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'paper_preset', 'label' => 'Papel'],
                    ['key' => 'grid', 'label' => 'Grade'],
                    ['key' => 'is_default', 'label' => 'Padrão'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => ProductLabelTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'paper_preset'],
                cellMapper: fn (object $record, string $key) => $key === 'grid'
                    ? "{$record->columns}×{$record->rows}"
                    : '',
            ),
            'settings.product-labels.export',
        );

        $registry->register(
            'price-tables',
            new ConfigurableCatalogExportHandler(
                key: 'price-tables',
                title: 'Tabelas de preço',
                filenamePrefix: 'tabelas-de-preco',
                permission: 'products.view',
                modelClass: PriceTable::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'purpose', 'label' => 'Finalidade'],
                    ['key' => 'is_default', 'label' => 'Padrão'],
                    ['key' => 'currency', 'label' => 'Moeda'],
                    ['key' => 'valid_from', 'label' => 'Válida de'],
                    ['key' => 'valid_until', 'label' => 'Válida até'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => PriceTableTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'currency'],
            ),
            'commercial.price-tables.export',
        );

        $registry->register(
            'service-activities',
            new ConfigurableCatalogExportHandler(
                key: 'service-activities',
                title: 'Atividades de serviço',
                filenamePrefix: 'atividades-de-servico',
                permission: 'fiscal.service_activities.manage',
                modelClass: ServiceActivity::class,
                columns: [
                    ['key' => 'service_code', 'label' => 'Código'],
                    ['key' => 'description', 'label' => 'Descrição'],
                    ['key' => 'iss_rate', 'label' => 'Alíquota ISS'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => ServiceActivityTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['service_code', 'description'],
                defaultOrderColumn: 'service_code',
            ),
            'fiscal.service-activities.export',
        );

        $registry->register(
            'tax-groups',
            new ConfigurableCatalogExportHandler(
                key: 'tax-groups',
                title: 'Tributações',
                filenamePrefix: 'tributacoes',
                permission: 'fiscal.tax_groups.manage',
                modelClass: TaxGroup::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'description', 'label' => 'Descrição'],
                    ['key' => 'is_default', 'label' => 'Padrão'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => TaxGroupTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'description'],
            ),
            'fiscal.tax-groups.export',
        );

        $registry->register(
            'ncms',
            new ConfigurableCatalogExportHandler(
                key: 'ncms',
                title: 'NCM',
                filenamePrefix: 'ncms',
                permission: 'fiscal.ncms.manage',
                modelClass: Ncm::class,
                columns: [
                    ['key' => 'code', 'label' => 'Código'],
                    ['key' => 'description', 'label' => 'Descrição'],
                    ['key' => 'start_date', 'label' => 'Início'],
                    ['key' => 'end_date', 'label' => 'Fim'],
                    ['key' => 'synced_at', 'label' => 'Sincronizado em'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => NcmTqlFields::definitions(),
                tql: $tql,
                postFilterConfigurator: fn (Builder $query, Request $request, array $filterValues) => $query->search($filterValues['search'] ?? null),
                defaultOrderColumn: 'code',
            ),
            'fiscal.ncms.export',
        );

        $registry->register(
            'operation-natures',
            new ConfigurableCatalogExportHandler(
                key: 'operation-natures',
                title: 'Naturezas de operação',
                filenamePrefix: 'naturezas-de-operacao',
                permission: 'fiscal.operation_natures.manage',
                modelClass: OperationNature::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'pattern', 'label' => 'Padrão'],
                    ['key' => 'direction', 'label' => 'Direção'],
                    ['key' => 'tax_group', 'label' => 'Tributação'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => OperationNatureTqlFields::definitions(),
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->with('taxGroup'),
                postFilterConfigurator: fn (Builder $query, Request $request, array $filterValues) => $query->search($filterValues['search'] ?? null),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'tax_group' => (string) ($record->taxGroup?->name ?? ''),
                    'pattern' => is_string($record->pattern)
                        ? (OperationNature::PATTERN_LABELS[$record->pattern] ?? '')
                        : '',
                    'direction' => is_string($record->direction)
                        ? (OperationNature::DIRECTION_LABELS[$record->direction] ?? '')
                        : '',
                    default => '',
                },
            ),
            'fiscal.operation-natures.export',
        );

        $registry->register(
            'interstate-rates',
            new ConfigurableCatalogExportHandler(
                key: 'interstate-rates',
                title: 'Alíquotas interestaduais',
                filenamePrefix: 'aliquotas-interestaduais',
                permission: null,
                modelClass: FiscalInterstateRate::class,
                columns: [
                    ['key' => 'origin_state', 'label' => 'UF origem'],
                    ['key' => 'dest_state', 'label' => 'UF destino'],
                    ['key' => 'rate_percent', 'label' => 'Alíquota (%)'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => FiscalInterstateRateTqlFields::definitions(),
                tql: $tql,
                postFilterConfigurator: fn (Builder $query, Request $request, array $filterValues) => $query->search($filterValues['search'] ?? null),
                defaultOrderColumn: 'origin_state',
            ),
            'fiscal.interstate-rates.export',
        );

        $registry->register(
            'contract-templates',
            new ConfigurableCatalogExportHandler(
                key: 'contract-templates',
                title: 'Modelos de contrato',
                filenamePrefix: 'modelos-de-contrato',
                permission: null,
                modelClass: ContractTemplate::class,
                columns: [
                    ['key' => 'name', 'label' => 'Nome'],
                    ['key' => 'type', 'label' => 'Tipo'],
                    ['key' => 'active', 'label' => 'Ativo'],
                    ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ],
                tqlFields: fn () => ContractTemplateTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name'],
                cellMapper: fn (object $record, string $key) => $key === 'type'
                    ? ContractTemplateTqlFields::typeLabel($record->type)
                    : '',
            ),
            'fiscal.contract-templates.export',
        );
    }
}
