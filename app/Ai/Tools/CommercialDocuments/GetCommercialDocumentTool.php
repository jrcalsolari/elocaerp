<?php

namespace App\Ai\Tools\CommercialDocuments;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CommercialDocumentScreens;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Support\Organization\LocationAccess;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Detalhe de um documento comercial (somente leitura): cabeçalho, partes, itens, títulos e ciclos de faturamento.
 */
class GetCommercialDocumentTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(private readonly AiAssistantContext $context) {}

    public function description(): Stringable|string
    {
        return 'Carrega um documento comercial pelo id (padrão: o registro aberto na tela): cabeçalho, partes, itens com custo do produto, '
            .'títulos financeiros vinculados e ciclos de faturamento. Somente leitura.';
    }

    public function handle(Request $request): Stringable|string
    {
        $id = $request->has('id') ? (string) $request->string('id') : ($this->context->currentRecord()['id'] ?? null);

        if (! is_string($id) || ! Str::isUuid($id)) {
            return $this->json(['error' => 'Informe o id do documento (nenhum registro aberto na tela).']);
        }

        $document = StatusDefinitionJoin::applyForCommercialDocuments(DB::table('commercial_documents'))
            ->whereNull('commercial_documents.deleted_at')
            ->where('commercial_documents.id', $id)
            ->tap(fn (Builder $query) => $this->scopeBranches($query))
            ->first([
                ...array_map(fn (string $column) => "commercial_documents.{$column}", [
                    'id', 'type', 'number', 'status', 'issue_date', 'start_date', 'end_date', 'valid_until',
                    'subtotal', 'discount', 'freight_amount', 'other_amount', 'total', 'notes', 'created_at', 'updated_at',
                    'origin_document_id', 'scheduled_date', 'occurred_at', 'commitment_type', 'operational_quantity',
                    'adjustment_index', 'adjustment_percent', 'adjustment_frequency_months', 'adjustment_base_date', 'last_adjusted_at',
                    'early_termination_penalty_percent', 'late_return_daily_fee',
                ]),
                StatusDefinitionJoin::labelColumn('commercial_documents.status'),
            ]);

        if ($document === null) {
            return $this->json(['error' => 'Documento não encontrado.']);
        }

        if ($error = $this->checkPermission(CommercialDocumentScreens::viewPermission($document->type))) {
            return $error;
        }

        $origin = $document->origin_document_id !== null
            ? DB::table('commercial_documents')
                ->whereNull('commercial_documents.deleted_at')
                ->where('commercial_documents.id', $document->origin_document_id)
                ->tap(fn (Builder $query) => $this->scopeBranches($query))
                ->first(['id', 'type', 'number', 'status', 'start_date', 'end_date'])
            : null;

        if ($origin !== null && ! $this->user()->can(CommercialDocumentScreens::viewPermission($origin->type))) {
            $origin = null;
        }

        $parties = DB::table('commercial_document_parties')
            ->join('partners', 'partners.id', '=', 'commercial_document_parties.partner_id')
            ->where('commercial_document_parties.commercial_document_id', $origin !== null && CommercialDocumentScreens::usesOriginParty($document->type) ? $origin->id : $id)
            ->get(['commercial_document_parties.role', 'partners.id as partner_id', 'partners.name']);

        $items = DB::table('commercial_document_items')
            ->leftJoin('products', 'products.id', '=', 'commercial_document_items.product_id')
            ->where('commercial_document_items.commercial_document_id', $id)
            ->orderBy('commercial_document_items.sort_order')
            ->limit(50)
            ->get([
                'commercial_document_items.description', 'commercial_document_items.quantity',
                'commercial_document_items.unit_price', 'commercial_document_items.discount', 'commercial_document_items.total',
                'commercial_document_items.shortage_quantity', 'products.id as product_id', 'products.name as product_name', 'products.cost_price',
            ]);

        $titles = $this->user()->can('financial.titles.view')
            ? StatusDefinitionJoin::apply(DB::table('financial_titles'), EntityType::FinancialTitle)
                ->whereNull('financial_titles.deleted_at')
                ->where('financial_titles.commercial_document_id', $id)
                ->orderBy('financial_titles.due_date')
                ->limit(30)
                ->get([
                    'financial_titles.id', 'financial_titles.type', 'financial_titles.status',
                    StatusDefinitionJoin::labelColumn('financial_titles.status'),
                    'financial_titles.amount', 'financial_titles.paid_amount', 'financial_titles.due_date', 'financial_titles.charge_kind',
                ])
            : null;

        $cycles = StatusDefinitionJoin::apply(DB::table('billing_cycles'), EntityType::BillingCycle)
            ->where('billing_cycles.commercial_document_id', $id)
            ->orderBy('billing_cycles.cycle_number')
            ->limit(30)
            ->get([
                'billing_cycles.cycle_number', 'billing_cycles.period_start', 'billing_cycles.period_end',
                'billing_cycles.due_date', 'billing_cycles.amount', 'billing_cycles.status',
                StatusDefinitionJoin::labelColumn('billing_cycles.status'),
            ]);

        return $this->json([
            'document' => $document,
            'origin_document' => $origin,
            'parties' => $parties,
            'items' => $items,
            'financial_titles' => $titles ?? 'sem permissão para ver títulos',
            'billing_cycles' => $cycles,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('UUID do documento (opcional; padrão = registro aberto).'),
        ];
    }

    /**
     * Mesmo recorte de filiais das telas: DB::table não passa pelo escopo global do model.
     */
    private function scopeBranches(Builder $query): void
    {
        if (! LocationAccess::shouldApplyScopes()) {
            return;
        }

        $access = app()->bound(LocationAccess::class) ? app(LocationAccess::class) : LocationAccess::resolveForAuthenticatedUser();

        if ($access->hasFullAccess()) {
            return;
        }

        $ids = $access->branchIds() ?? [];
        $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('commercial_documents.branch_id', $ids);
    }
}
