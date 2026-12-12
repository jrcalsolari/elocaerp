<?php

namespace App\Ai\Catalog\Entities;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\InterstateRates\SyncInterstateRatesTool;
use App\Ai\Tools\ServiceActivities\LookupLc116Tool;
use App\Http\Requests\Fiscal\StoreContractTemplateRequest;
use App\Http\Requests\Fiscal\StoreInterstateRateRequest;
use App\Http\Requests\Fiscal\StoreOperationNatureRequest;
use App\Http\Requests\Fiscal\StoreServiceActivityRequest;
use App\Http\Requests\Fiscal\UpdateContractTemplateRequest;
use App\Http\Requests\Fiscal\UpdateInterstateRateRequest;
use App\Http\Requests\Fiscal\UpdateOperationNatureRequest;
use App\Http\Requests\Fiscal\UpdateServiceActivityRequest;
use App\Models\ContractTemplate;
use App\Models\FiscalInterstateRate;
use App\Models\OperationNature;
use App\Models\ServiceActivity;
use App\Models\TaxGroup;
use App\Services\Fiscal\FiscalCatalogSyncService;
use App\Support\Tql\ContractTemplateTqlFields;
use App\Support\Tql\FiscalInterstateRateTqlFields;
use App\Support\Tql\OperationNatureTqlFields;
use App\Support\Tql\ServiceActivityTqlFields;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cadastros fiscais atendidos pelo copiloto genérico.
 */
final class FiscalEntitySpecs
{
    /**
     * @return list<EntityAgentSpec>
     */
    public static function all(): array
    {
        return [self::contractTemplates(), self::serviceActivities(), self::interstateRates(), self::operationNatures()];
    }

    private static function contractTemplates(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'contract-templates',
            label: 'modelos de contrato',
            entityLabel: 'modelo de contrato',
            entityType: 'contract_template',
            route: 'fiscal.contract-templates.index',
            model: ContractTemplate::class,
            permissions: [
                'view' => 'fiscal.contract_templates.view',
                'create' => 'fiscal.contract_templates.create',
                'update' => 'fiscal.contract_templates.update',
                'delete' => 'fiscal.contract_templates.delete',
            ],
            fields: [
                'name' => 'Nome, único na empresa',
                'type' => 'Tipo: rental (locação) ou service (serviço)',
                'content' => 'Texto do contrato',
                'active' => 'Ativo (padrão true)',
            ],
            searchColumns: ['name'],
            listColumns: ['name', 'type', 'active'],
            tqlFields: fn () => ContractTemplateTqlFields::definitions(),
            storeRequest: StoreContractTemplateRequest::class,
            updateRequest: UpdateContractTemplateRequest::class,
            routeParameter: 'contractTemplate',
            description: 'Modelos de contrato usados nas locações e serviços.',
        );
    }

    private static function serviceActivities(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'service-activities',
            label: 'atividades de serviço',
            entityLabel: 'atividade de serviço',
            entityType: 'service_activity',
            route: 'fiscal.service-activities.index',
            model: ServiceActivity::class,
            permissions: [
                'view' => 'fiscal.service_activities.view',
                'create' => 'fiscal.service_activities.create',
                'update' => 'fiscal.service_activities.update',
                'delete' => 'fiscal.service_activities.delete',
            ],
            fields: [
                'description' => 'Descrição da atividade',
                'service_code' => 'Código do serviço (LC 116), único',
                'iss_rate' => 'Alíquota de ISS (%)',
                'iss_exigibility' => 'Exigibilidade do ISS: 1 a 7 (1 = exigível)',
                'nbs_code' => 'Código NBS com 9 dígitos, único',
                'taxation_code' => 'Código de tributação municipal',
                'incidence_ibge' => 'IBGE do município de incidência',
                'pis_rate' => 'Retenção de PIS (%)',
                'cofins_rate' => 'Retenção de COFINS (%)',
                'csll_rate' => 'Retenção de CSLL (%)',
                'ir_rate' => 'Retenção de IR (%)',
                'inss_rate' => 'Retenção de INSS (%)',
                'active' => 'Ativa (padrão true)',
            ],
            searchColumns: ['service_code', 'description'],
            listColumns: ['service_code', 'description', 'iss_rate', 'nbs_code', 'active'],
            tqlFields: fn () => ServiceActivityTqlFields::definitions(),
            storeRequest: StoreServiceActivityRequest::class,
            updateRequest: UpdateServiceActivityRequest::class,
            routeParameter: 'serviceActivity',
            displayColumn: 'description',
            rules: ['Use LookupLc116Tool para achar o código e a descrição oficiais da LC 116.'],
            defaultSort: 'description',
            description: 'Atividades de serviço da NFS-e (LC 116, ISS e retenções).',
            listFilter: true,
            extraTools: fn (AiAssistantContext $context): array => [new LookupLc116Tool],
        );
    }

    private static function interstateRates(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'interstate-rates',
            label: 'alíquotas interestaduais',
            entityLabel: 'alíquota interestadual',
            entityType: 'interstate_rate',
            route: 'fiscal.interstate-rates.index',
            model: FiscalInterstateRate::class,
            permissions: [
                'view' => 'fiscal.interstate_rates.view',
                'create' => 'fiscal.interstate_rates.create',
                'update' => 'fiscal.interstate_rates.update',
                'delete' => 'fiscal.interstate_rates.delete',
            ],
            fields: [
                'origin_state' => 'UF de origem (2 letras)',
                'dest_state' => 'UF de destino (2 letras, diferente da origem)',
                'rate_percent' => 'Alíquota de ICMS interestadual (%)',
                'active' => 'Ativa (padrão true)',
            ],
            searchColumns: [],
            listColumns: ['origin_state', 'dest_state', 'rate_percent', 'active'],
            tqlFields: fn () => FiscalInterstateRateTqlFields::definitions(),
            storeRequest: StoreInterstateRateRequest::class,
            updateRequest: UpdateInterstateRateRequest::class,
            routeParameter: 'fiscalInterstateRate',
            displayColumn: 'origin_state',
            rules: [
                'É um catálogo central, compartilhado por todas as empresas: altere só com pedido explícito.',
                'Para carregar a tabela CONFAZ completa, use SyncInterstateRatesTool.',
            ],
            defaultSort: 'origin_state',
            description: 'Alíquotas de ICMS interestadual (CONFAZ) por UF de origem e destino.',
            searchUsing: fn (Builder $query, string $search) => $query->search($search),
            extraTools: fn (AiAssistantContext $context): array => [new SyncInterstateRatesTool(app(FiscalCatalogSyncService::class))],
        );
    }

    private static function operationNatures(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'operation-natures',
            label: 'naturezas de operação',
            entityLabel: 'natureza de operação',
            entityType: 'operation_nature',
            route: 'fiscal.operation-natures.index',
            model: OperationNature::class,
            permissions: [
                'view' => 'fiscal.operation_natures.view',
                'create' => 'fiscal.operation_natures.create',
                'update' => 'fiscal.operation_natures.update',
                'delete' => 'fiscal.operation_natures.delete',
            ],
            fields: [
                'name' => 'Nome (ex.: Venda de mercadoria)',
                'pattern' => 'Padrão da operação (ex.: sale, rental, return)',
                'direction' => 'Direção: out (saída) ou in (entrada)',
                'tax_group_id' => 'Grupo tributário',
                'cfop_internal' => 'CFOP para operação dentro do estado',
                'cfop_interstate' => 'CFOP para operação interestadual',
                'active' => 'Ativa (padrão true)',
            ],
            searchColumns: [],
            listColumns: ['name', 'pattern', 'direction', 'cfop_internal', 'cfop_interstate', 'active'],
            tqlFields: fn () => OperationNatureTqlFields::definitions(),
            storeRequest: StoreOperationNatureRequest::class,
            updateRequest: UpdateOperationNatureRequest::class,
            routeParameter: 'operationNature',
            relations: [
                'tax_group_id' => ['model' => TaxGroup::class, 'search' => ['name'], 'label' => 'grupo tributário'],
            ],
            rules: ['Os CFOPs precisam existir no catálogo fiscal ativo.'],
            with: ['taxGroup'],
            description: 'Naturezas de operação fiscal (CFOP e grupo tributário por tipo de operação).',
            listFilter: true,
            searchUsing: fn (Builder $query, string $search) => $query->search($search),
        );
    }
}
