<?php

namespace App\Ai\Catalog\Entities;

use App\Ai\Capabilities\CapabilityScope;
use App\Enums\EntityType;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\BankSlip;
use App\Models\BillingCycle;
use App\Models\FieldPending;
use App\Models\FieldVisit;
use App\Models\FiscalDocument;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Services\Status\StatusService;
use App\Services\Stock\StockService;
use App\Support\Fiscal\BillingCycleBillability;
use App\Support\Http\AppliesBillingCycleListFilters;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\BankSlipTqlFields;
use App\Support\Tql\BillingCycleTqlFields;
use App\Support\Tql\FieldPendingTqlFields;
use App\Support\Tql\FieldVisitTqlFields;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\StockBalanceTqlFields;
use App\Support\Tql\StockMovementTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Telas operacionais atendidas pelo copiloto genérico só para consulta: visitas, pendências, notas fiscais,
 * equipamentos e movimentações de estoque. Gravações dessas telas têm fluxo próprio (transições, SEFAZ, razão de
 * estoque) e continuam na interface; o assistente responde com os mesmos filtros da listagem.
 */
final class OperationalEntitySpecs
{
    private const FISCAL_TYPE_LABELS = [
        'rental_invoice' => 'Fatura de locação',
        'nfse' => 'NFS-e',
        'nfe' => 'NF-e',
        'nfce' => 'NFC-e',
        'nf_purchase' => 'NF de compra',
    ];

    /**
     * @return list<EntityAgentSpec>
     */
    public static function all(): array
    {
        return [self::fieldVisits(), self::fieldPendings(), self::fiscalDocuments(), self::equipments(), self::stockMovements(), self::stockTransfers(), self::stockBalances(), self::billingCycles(), self::bankSlips()];
    }

    private static function fieldVisits(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-visits',
            domain: CapabilityScope::DOMAIN_FIELD,
            label: 'visitas de campo',
            entityLabel: 'visita',
            entityType: 'field_visit',
            route: 'field.visits.index',
            model: FieldVisit::class,
            permissions: ['view' => 'field.visits.view'],
            fields: [
                'sequence' => 'Número da visita dentro da O.S.',
                'status' => 'Situação (catálogo de Status da visita)',
                'scheduled_at' => 'Agendada para',
                'responsible_technician_id' => 'Técnico responsável',
                'field_activity_type_id' => 'Tipo de atividade',
                'sla_on_site_due_at' => 'Prazo de SLA para chegada',
                'impediment_notes' => 'Impedimento registrado',
            ],
            searchColumns: ['sequence'],
            listColumns: ['sequence', 'status', 'scheduled_at', 'sla_on_site_due_at', 'impediment_notes'],
            tqlFields: fn () => FieldVisitTqlFields::definitions(),
            rules: [
                'Agendar, reagendar ou mudar a situação de uma visita: use as ações da tela (com confirmação).',
                'Visitas atrasadas: scheduled_at no passado e situação ainda não concluída.',
            ],
            defaultSort: 'scheduled_at',
            scope: fn (Builder $query) => $query->whereNull('archived_at')->with([
                'serviceOrder:id,number',
                'responsibleTechnician.partner:id,name',
                'activityType:id,name',
            ]),
            description: 'Visitas de campo (agenda dos técnicos): consulta por situação, técnico, data e O.S.',
            listFilter: true,
            statusEntity: EntityType::FieldVisit,
            present: fn (Model $visit): array => [
                'service_order' => $visit->serviceOrder?->number,
                'technician' => $visit->responsibleTechnician?->partner?->name,
                'activity_type' => $visit->activityType?->name,
            ],
            views: [
                'field.dispatch.calendar' => 'agenda de despacho por dia/semana',
                'field.dispatch.timeline' => 'linha do tempo de despacho por técnico',
                'field.dispatch.map' => 'mapa de despacho com visitas e técnicos',
                'field.control-panel.index' => 'painel de controle de campo com os indicadores do dia',
                'field.routes.history' => 'histórico de rotas percorridas pelos técnicos',
            ],
        );
    }

    private static function fieldPendings(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-pendings',
            domain: CapabilityScope::DOMAIN_FIELD,
            label: 'pendências de campo',
            entityLabel: 'pendência',
            entityType: 'field_pending',
            route: 'field.pendings.index',
            model: FieldPending::class,
            permissions: ['view' => 'field.pendings.view'],
            fields: [
                'title' => 'Título da pendência',
                'description' => 'Descrição',
                'status' => 'Situação (catálogo de Status da pendência)',
                'due_at' => 'Prazo',
                'resolved_at' => 'Resolvida em',
                'visible_to_customer' => 'Visível ao cliente',
            ],
            searchColumns: ['title', 'description'],
            listColumns: ['title', 'status', 'due_at', 'resolved_at', 'visible_to_customer'],
            tqlFields: fn () => FieldPendingTqlFields::definitions(),
            rules: ['Registrar, editar ou resolver uma pendência: use as ações da tela (com confirmação).'],
            defaultSort: 'id',
            scope: fn (Builder $query) => $query->with(['serviceOrder:id,number', 'asset:id,asset_tag'])->orderByDesc('created_at'),
            description: 'Pendências abertas em visitas de campo: consulta por situação, prazo, O.S. e equipamento.',
            listFilter: true,
            statusEntity: EntityType::FieldPending,
            present: fn (Model $pending): array => [
                'service_order' => $pending->serviceOrder?->number,
                'asset_tag' => $pending->asset?->asset_tag,
            ],
        );
    }

    private static function fiscalDocuments(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'fiscal-documents',
            domain: CapabilityScope::DOMAIN_FISCAL,
            label: 'documentos fiscais',
            entityLabel: 'documento fiscal',
            entityType: 'fiscal_document',
            route: 'fiscal.documents.index',
            model: FiscalDocument::class,
            permissions: ['view' => 'fiscal.documents.view'],
            fields: [
                'type' => 'Tipo: '.collect(self::FISCAL_TYPE_LABELS)->map(fn (string $label, string $key) => "{$key} ({$label})")->join(', '),
                'status' => 'Situação (catálogo de Status do documento fiscal)',
                'number' => 'Número',
                'access_key' => 'Chave de acesso',
                'issue_date' => 'Emissão',
                'total' => 'Valor total',
                'tax_total' => 'Total de impostos',
            ],
            searchColumns: ['number', 'access_key'],
            listColumns: ['type', 'number', 'status', 'issue_date', 'total', 'tax_total'],
            tqlFields: fn () => FiscalDocumentTqlFields::definitions(),
            rules: [
                'Transmitir, consultar, cancelar, corrigir ou inutilizar documento fiscal: use as ações da tela (com confirmação); rejeições têm o assistente de rejeição próprio.',
                'Valores vêm do banco: some e conte apenas com o que QueryEntityTool devolver.',
            ],
            defaultSort: 'id',
            scope: fn (Builder $query) => $query->with(['partner:id,name', 'branch:id,name'])->orderByDesc('issue_date'),
            description: 'Documentos fiscais (NF-e, NFS-e, NFC-e, faturas de locação e NF de compra): consulta por tipo, situação, período e valor.',
            listFilter: true,
            statusEntity: EntityType::FiscalDocument,
            present: fn (Model $document): array => [
                'type_label' => self::FISCAL_TYPE_LABELS[(string) $document->getRawOriginal('type')] ?? $document->getRawOriginal('type'),
                'partner' => $document->partner?->name,
                'branch' => $document->branch?->name,
            ],
            sumColumns: ['total' => 'Valor total', 'tax_total' => 'Impostos', 'withholding_amount' => 'Retenções', 'net_amount' => 'Valor líquido'],
            views: ['fiscal.reports.withholdings' => 'relatório de retenções (ISS, IR, INSS, PIS/COFINS/CSLL) por período'],
        );
    }

    private static function equipments(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'equipments',
            domain: CapabilityScope::DOMAIN_OPERATION,
            label: 'equipamentos (bens patrimoniais)',
            entityLabel: 'equipamento',
            entityType: 'asset',
            route: 'products.equipments.index',
            model: Asset::class,
            permissions: ['view' => 'products.equipments.view'],
            fields: [
                'serial_number' => 'Número de série',
                'asset_tag' => 'Patrimônio / etiqueta',
                'status' => 'Situação (catálogo de Status do equipamento)',
                'product_id' => 'Produto do equipamento',
                'warehouse_id' => 'Depósito atual',
            ],
            searchColumns: ['serial_number', 'asset_tag'],
            listColumns: ['serial_number', 'asset_tag', 'status'],
            tqlFields: fn () => AssetTqlFields::definitions(),
            rules: ['Cadastrar, alterar ou excluir equipamentos: use as ações da tela (com confirmação).'],
            defaultSort: 'serial_number',
            scope: fn (Builder $query) => $query->with(['product:id,name', 'warehouse:id,name', 'branch:id,name']),
            description: 'Equipamentos (bens com número de série): consulta por situação, produto, depósito e filial.',
            listFilter: true,
            statusEntity: EntityType::Asset,
            present: fn (Model $asset): array => [
                'product' => $asset->product?->name,
                'warehouse' => $asset->warehouse?->name,
                'branch' => $asset->branch?->name,
            ],
            views: ['availability.index' => 'disponibilidade de equipamentos por período para locação'],
        );
    }

    private static function stockMovements(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'stock-movements',
            domain: CapabilityScope::DOMAIN_STOCK,
            label: 'movimentações de estoque',
            entityLabel: 'movimentação',
            entityType: 'stock_movement',
            route: 'stock.movements.index',
            model: StockMovement::class,
            permissions: ['view' => 'stock.view'],
            fields: [
                'type' => 'Tipo: '.collect(StockMovementType::cases())->map(fn (StockMovementType $type) => "{$type->value} ({$type->label()})")->join(', '),
                'track' => 'Trilha do estoque: sale (venda) ou rental (locação)',
                'quantity' => 'Quantidade movimentada',
                'balance_after' => 'Saldo após a movimentação',
                'notes' => 'Observações',
            ],
            searchColumns: [],
            listColumns: ['type', 'track', 'quantity', 'balance_after', 'notes', 'created_at'],
            tqlFields: fn () => StockMovementTqlFields::definitions(),
            rules: [
                'O razão de estoque é imutável: ajustes e transferências entram como novos lançamentos pelas ações da tela (com confirmação), nunca editando movimentos.',
                'A busca livre procura pelo nome ou SKU do produto.',
            ],
            defaultSort: 'id',
            scope: fn (Builder $query) => $query->with(['product:id,name,sku', 'warehouse:id,name', 'destinationWarehouse:id,name'])->orderByDesc('created_at'),
            description: 'Movimentações de estoque (razão): consulta por produto, tipo, depósito e período.',
            listFilter: true,
            searchUsing: fn (Builder $query, string $search) => app(StockService::class)->applyProductSearch($query, $search),
            present: fn (Model $movement): array => [
                'type_label' => $movement->getAttribute('type') instanceof StockMovementType ? $movement->getAttribute('type')->label() : $movement->getAttribute('type'),
                'product' => $movement->product?->name,
                'sku' => $movement->product?->sku,
                'warehouse' => $movement->warehouse?->name,
                'destination_warehouse' => $movement->destinationWarehouse?->name,
            ],
        );
    }

    private static function stockTransfers(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'stock-transfers',
            domain: CapabilityScope::DOMAIN_STOCK,
            label: 'transferências de estoque',
            entityLabel: 'transferência',
            entityType: 'stock_transfer',
            route: 'stock.transfers.index',
            model: StockMovement::class,
            permissions: ['view' => 'stock.transfer'],
            fields: [
                'quantity' => 'Quantidade transferida',
                'warehouse_id' => 'Depósito de origem',
                'destination_warehouse_id' => 'Depósito de destino',
                'notes' => 'Observações',
            ],
            searchColumns: [],
            listColumns: ['quantity', 'notes', 'created_at'],
            tqlFields: fn () => StockMovementTqlFields::definitions(),
            rules: ['Novas transferências entram pelas ações da tela (com confirmação); o razão de estoque é imutável.', 'A busca livre procura pelo nome ou SKU do produto.'],
            defaultSort: 'id',
            scope: fn (Builder $query) => $query->transfers()
                ->with(['product:id,name,sku', 'warehouse:id,name', 'destinationWarehouse:id,name', 'asset:id,asset_tag'])
                ->orderByDesc('created_at'),
            description: 'Transferências entre depósitos: consulta por produto, origem, destino e período.',
            listFilter: true,
            searchUsing: fn (Builder $query, string $search) => app(StockService::class)->applyProductSearch($query, $search),
            present: fn (Model $movement): array => [
                'product' => $movement->product?->name,
                'sku' => $movement->product?->sku,
                'from_warehouse' => $movement->warehouse?->name,
                'to_warehouse' => $movement->destinationWarehouse?->name,
                'asset_tag' => $movement->asset?->asset_tag,
            ],
        );
    }

    private static function stockBalances(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'stock-balances',
            domain: CapabilityScope::DOMAIN_STOCK,
            label: 'saldos de estoque',
            entityLabel: 'saldo',
            entityType: 'stock_balance',
            route: 'stock.index',
            model: StockBalance::class,
            permissions: ['view' => 'stock.view'],
            fields: [
                'product_id' => 'Produto',
                'warehouse_id' => 'Depósito',
                'quantity' => 'Quantidade em estoque',
                'reserved_quantity' => 'Quantidade reservada',
            ],
            searchColumns: [],
            listColumns: ['quantity', 'reserved_quantity'],
            tqlFields: fn () => StockBalanceTqlFields::definitions(),
            rules: [
                'Disponível = quantidade − reservado (já vem calculado em available).',
                'Ajustes e transferências de saldo: use as ações da tela (com confirmação).',
                'A busca livre procura pelo nome ou SKU do produto.',
            ],
            defaultSort: 'product_id',
            scope: fn (Builder $query) => $query->forSaleQuantity()->with(['product:id,name,sku', 'warehouse:id,name']),
            description: 'Posição de estoque por produto e depósito: quantidade, reservado e disponível.',
            listFilter: true,
            searchUsing: fn (Builder $query, string $search) => app(StockService::class)->applyProductSearch($query, $search),
            present: fn (Model $balance): array => [
                'product' => $balance->product?->name,
                'sku' => $balance->product?->sku,
                'warehouse' => $balance->warehouse?->name,
                'available' => round((float) $balance->getAttribute('quantity') - (float) $balance->getAttribute('reserved_quantity'), 4),
            ],
        );
    }

    private static function billingCycles(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'billing-cycles',
            domain: CapabilityScope::DOMAIN_OPERATION,
            label: 'ciclos de faturamento',
            entityLabel: 'ciclo de faturamento',
            entityType: 'billing_cycle',
            route: 'fiscal.billing.index',
            model: BillingCycle::class,
            permissions: ['view' => 'fiscal.billing.invoice'],
            fields: [
                'cycle_number' => 'Número do ciclo dentro do contrato',
                'period_start' => 'Início do período cobrado',
                'period_end' => 'Fim do período cobrado',
                'due_date' => 'Vencimento',
                'amount' => 'Valor do ciclo',
                'status' => 'Situação (catálogo de Status do ciclo de faturamento)',
            ],
            searchColumns: ['cycle_number'],
            listColumns: ['cycle_number', 'period_start', 'period_end', 'due_date', 'amount', 'status'],
            tqlFields: function (): array {
                $fields = TqlRelationValues::enrichBillingCycleFields(BillingCycleTqlFields::definitions());
                $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::BillingCycle);

                return $fields;
            },
            displayColumn: 'cycle_number',
            rules: [
                'Campos calculados aceitos no TQL: billable = true (pronto para faturar), has_title = false (sem título gerado), generate_date (data de geração da fatura) e customer.',
                'Gerar título, estornar ou emitir NFS-e de um ciclo: use as ações da tela (com confirmação), só com pedido explícito do usuário.',
                'Quando um ciclo não pode ser faturado, mostre blocking_reason como está.',
            ],
            defaultSort: 'billing_cycles.due_date',
            scope: fn (Builder $query) => $query
                ->select('billing_cycles.*')
                ->join('commercial_documents', 'billing_cycles.commercial_document_id', '=', 'commercial_documents.id')
                ->with([
                    'document:id,number,type,status,branch_id,sales_channel_id,warehouse_id,start_date,end_date,issue_date,total,metadata',
                    'document.parties' => fn ($parties) => $parties->whereIn('role', ['customer', 'client'])->with('partner:id,name'),
                    'financialTitle.fiscalDocument:id,type,number,status',
                ]),
            description: 'Ciclos de faturamento dos contratos de locação: vencimentos, valores, situação e o que está pronto para faturar.',
            listFilter: true,
            filterUsing: fn (Builder $query, $request, array $fields, $tql) => AppliesBillingCycleListFilters::apply($query, $request, $fields, $tql),
            validateTqlUsing: fn (Builder $query, string $tql, array $fields, $tqlService) => AppliesBillingCycleListFilters::validateTql($query, $tql, $fields, $tqlService),
            statusEntity: EntityType::BillingCycle,
            present: fn (Model $cycle): array => [
                'contract' => $cycle->document?->number,
                'customer' => $cycle->document?->parties->first()?->partner?->name,
                'billable' => BillingCycleBillability::isBillable($cycle),
                'blocking_reason' => BillingCycleBillability::blockingReason($cycle),
                'has_title' => $cycle->financialTitle !== null,
            ],
            sumColumns: ['amount' => 'Valor'],
        );
    }

    private static function bankSlips(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'bank-slips',
            domain: CapabilityScope::DOMAIN_FINANCIAL,
            label: 'boletos',
            entityLabel: 'boleto',
            entityType: 'bank_slip',
            route: 'financial.boletos.index',
            model: BankSlip::class,
            permissions: ['view' => 'financial.boletos.view'],
            fields: [
                'our_number' => 'Nosso número no banco',
                'document_number' => 'Número do documento',
                'status' => 'Situação (catálogo de Status de boletos, segue o retorno do banco)',
                'is_current' => 'Boleto vigente do título (reemissões deixam o anterior não vigente)',
            ],
            searchColumns: ['our_number', 'document_number'],
            listColumns: ['our_number', 'document_number', 'status', 'is_current', 'created_at'],
            tqlFields: function (): array {
                $fields = BankSlipTqlFields::definitions();
                $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::BankSlip);

                return $fields;
            },
            displayColumn: 'our_number',
            rules: [
                'Gerar remessa CNAB: use as ações da tela (com confirmação). O retorno do banco é um arquivo enviado na tela.',
                'Valor e vencimento são do título financeiro do boleto (title_amount, title_due_date); não some valores, cite os registros.',
                'Boletos rejeitados ou pendentes de baixa no banco merecem destaque: proponha a ação adequada (ex.: nova remessa) ou explique o passo na tela quando depender de arquivo.',
            ],
            defaultSort: 'created_at',
            scope: fn (Builder $query) => $query
                ->with(['financialTitle:id,description,amount,due_date,partner_id', 'financialTitle.partner:id,name', 'financialAccount:id,name,bank_code'])
                ->orderByDesc('created_at'),
            description: 'Boletos emitidos para os títulos a receber: situação no banco, vencimento, cliente e conta de cobrança.',
            statusEntity: EntityType::BankSlip,
            present: fn (Model $slip): array => [
                'title' => $slip->financialTitle?->description,
                'title_amount' => $slip->financialTitle?->amount,
                'title_due_date' => $slip->financialTitle?->due_date?->toDateString(),
                'customer' => $slip->financialTitle?->partner?->name,
                'account' => $slip->financialAccount?->name,
            ],
        );
    }
}
