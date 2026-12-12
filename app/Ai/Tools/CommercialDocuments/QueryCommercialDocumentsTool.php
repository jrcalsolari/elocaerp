<?php

namespace App\Ai\Tools\CommercialDocuments;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CommercialDocumentScreens;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Support\Organization\LocationAccess;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Consulta somente leitura dos documentos do tipo da tela: totais por situação e uma lista curta.
 */
class QueryCommercialDocumentsTool implements Tool
{
    use AuthorizesErpTool;
    use ResolvesCommercialDocumentScope;

    public function __construct(private readonly AiAssistantContext $context) {}

    public function description(): Stringable|string
    {
        $type = $this->screenType($this->context);

        $party = CommercialDocumentScreens::partyLabel($type);

        return "Consulta documentos do tipo {$type} (somente leitura). Filtros opcionais: status, customer (nome do {$party}), "
            .'issued_from/issued_to (YYYY-MM-DD), ending_before (fim antes de YYYY-MM-DD), min_total. '
            .'Retorna by_status (status, status_label = nome cadastrado da situação, quantidade e soma), total, rows (até 30: id, number, status, status_label, customer (nome do '.$party.'), total, issue_date, start_date, end_date). Ao responder, mostre sempre status_label (nunca a chave técnica).';
    }

    public function handle(Request $request): Stringable|string
    {
        $type = $this->screenType($this->context);

        if ($error = $this->checkPermission($this->permissionForType($type))) {
            return $error;
        }

        $statusEntity = CommercialDocumentType::tryFrom($type)?->statusEntityType() ?? EntityType::CommercialDocument;

        $query = DB::table('commercial_documents')
            ->whereNull('commercial_documents.deleted_at')
            ->where('commercial_documents.type', $type);

        StatusDefinitionJoin::apply($query, $statusEntity);
        $this->applyLocation($query);
        $this->applyFilters($query, $request->all(), $type);

        $byStatus = (clone $query)
            ->select('commercial_documents.status')
            ->addSelect(StatusDefinitionJoin::aggregatedLabelColumn('commercial_documents.status'))
            ->selectRaw('COUNT(*) AS count, SUM(commercial_documents.total) AS amount')
            ->groupBy('commercial_documents.status')
            ->get()
            ->map(fn ($row) => ['status' => $row->status, 'status_label' => $row->status_label, 'count' => (int) $row->count, 'amount' => round((float) $row->amount, 2)])
            ->all();

        $partyRoles = CommercialDocumentScreens::partyRoles($type);
        $partyDocumentColumn = CommercialDocumentScreens::usesOriginParty($type)
            ? DB::raw('COALESCE(commercial_documents.origin_document_id, commercial_documents.id)')
            : 'commercial_documents.id';

        $rows = (clone $query)
            ->leftJoin('commercial_document_parties as customer_party', function ($join) use ($partyRoles, $partyDocumentColumn) {
                $join->on('customer_party.commercial_document_id', '=', $partyDocumentColumn)
                    ->whereIn('customer_party.role', $partyRoles);
            })
            ->leftJoin('partners', 'partners.id', '=', 'customer_party.partner_id')
            ->orderByDesc('commercial_documents.issue_date')
            ->limit(30)
            ->get([
                'commercial_documents.id', 'commercial_documents.number', 'commercial_documents.status',
                StatusDefinitionJoin::labelColumn('commercial_documents.status'),
                'partners.name as customer', 'commercial_documents.total', 'commercial_documents.issue_date',
                'commercial_documents.start_date', 'commercial_documents.end_date',
            ]);

        return $this->json([
            'type' => $type,
            'total' => (clone $query)->count(),
            'by_status' => $byStatus,
            'rows' => $rows->unique('id')->values(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->description('Situação: chave (ex.: draft, approved) ou o nome cadastrado em Status (ex.: Rascunho).'),
            'customer' => $schema->string()->description('Parte do nome do cliente (ou do fornecedor, nas compras).'),
            'issued_from' => $schema->string()->description('Emissão a partir de (YYYY-MM-DD).'),
            'issued_to' => $schema->string()->description('Emissão até (YYYY-MM-DD).'),
            'ending_before' => $schema->string()->description('Fim do contrato antes de (YYYY-MM-DD).'),
            'min_total' => $schema->number()->description('Valor total mínimo.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters, string $type): void
    {
        $date = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;

        if (is_string($filters['status'] ?? null) && $filters['status'] !== '') {
            $status = trim($filters['status']);
            $query->where(fn (Builder $where) => $where->where('commercial_documents.status', $status)
                ->orWhere(StatusDefinitionJoin::ALIAS.'.label', $status));
        }

        if ($from = $date($filters['issued_from'] ?? null)) {
            $query->where('commercial_documents.issue_date', '>=', $from);
        }

        if ($to = $date($filters['issued_to'] ?? null)) {
            $query->where('commercial_documents.issue_date', '<=', $to);
        }

        if ($ending = $date($filters['ending_before'] ?? null)) {
            $query->where('commercial_documents.end_date', '<', $ending);
        }

        if (is_numeric($filters['min_total'] ?? null)) {
            $query->where('commercial_documents.total', '>=', (float) $filters['min_total']);
        }

        if (is_string($filters['customer'] ?? null) && trim($filters['customer']) !== '') {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($filters['customer'])).'%';
            $query->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->join('partners', 'partners.id', '=', 'commercial_document_parties.partner_id')
                ->whereRaw('commercial_document_parties.commercial_document_id = '.(CommercialDocumentScreens::usesOriginParty($type)
                    ? 'COALESCE(commercial_documents.origin_document_id, commercial_documents.id)'
                    : 'commercial_documents.id'))
                ->whereIn('commercial_document_parties.role', CommercialDocumentScreens::partyRoles($type))
                ->where('partners.name', 'like', $term));
        }
    }

    private function applyLocation(Builder $query): void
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
