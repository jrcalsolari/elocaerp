<?php

namespace App\Reports\Engines;

use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Enums\ServiceOrderMaintenanceType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\CommercialDocumentParty;
use App\Models\FieldVisit;
use App\Models\PartnerAddress;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\CommercialDocumentTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CommercialDocumentReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'commercial_document';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $preset = (string) $definition->option('preset', 'vendas');
        $types = $definition->option('types', ['sale']);
        $columns = ReportColumnRegistry::columnsFor($definition) ?? $this->columnsForPreset($preset);
        $query = CommercialDocument::query()
            ->with([
                'branch:id,name',
                'salesChannel:id,name',
                'parties.partner:id,name',
                'items.product:id,name,cost_price',
            ]);

        $query->whereIn('type', $types);

        if ($preset === 'os') {
            $openStatuses = collect(FieldVisitStatus::cases())
                ->reject(fn (FieldVisitStatus $status) => $status->isTerminal())
                ->map(fn (FieldVisitStatus $status) => $status->value)
                ->values()
                ->all();

            $query->with([
                'fieldActivityType:id,name',
                'serviceAddress:id,street,city,state',
            ])->withCount([
                'fieldVisits as visit_count' => fn (Builder $q) => $q->whereNull('archived_at'),
                'fieldVisits as open_visits' => fn (Builder $q) => $q
                    ->whereNull('archived_at')
                    ->whereIn('status', $openStatuses),
            ]);
        }

        if ($definition->option('pdv_only', false)) {
            $query->whereNotNull('pdv_session_id');
        }

        if ($definition->option('exchange_only', false)) {
            $query->where('metadata->is_exchange', true);
        }

        if ($definition->option('exclude_exchange', false)) {
            $query->where(function (Builder $q) {
                $q->where('metadata->is_exchange', false)
                    ->orWhereNull('metadata->is_exchange');
            });
        }

        $this->applyBranchFilter($query, $filters);
        $this->applyDateRange($query, $filters, 'issue_date');

        if (filled($filters['delivery_from'] ?? null)) {
            $query->whereDate('due_at', '>=', $filters['delivery_from']);
        }

        if (filled($filters['delivery_to'] ?? null)) {
            $query->whereDate('due_at', '<=', $filters['delivery_to']);
        }

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if (filled($filters['partner_id'] ?? null)) {
            $query->whereHas('parties', fn (Builder $q) => $q
                ->where('role', 'customer')
                ->where('partner_id', $filters['partner_id']));
        }

        if (($filters['seller_id'] ?? []) !== []) {
            $query->whereHas('parties', fn (Builder $q) => $q
                ->where('role', 'salesperson')
                ->whereIn('partner_id', $filters['seller_id']));
        }

        if (($filters['sales_channel_id'] ?? []) !== []) {
            $query->whereIn('sales_channel_id', $filters['sales_channel_id']);
        }

        if (filled($filters['cost_center_id'] ?? null) && $filters['cost_center_id'] !== []) {
            $query->whereIn('cost_center_id', (array) $filters['cost_center_id']);
        }

        if (filled($filters['maintenance_type'] ?? null)) {
            $query->where('metadata->maintenance_type', $filters['maintenance_type']);
        }

        $types = (array) $definition->option('types', ['sale']);
        $this->tql->applySafely(
            $query,
            $filters['tql'] ?? '',
            CommercialDocumentTqlFields::forReportTypes($types),
        );

        $totalCount = (clone $query)->count();
        $totalValue = (float) (clone $query)->sum('total');

        $this->applyReportQuerySort($query, $definition, $filters, 'issue_date', 'desc');

        $documents = $query
            ->limit((int) ($filters['per_page'] ?? 200))
            ->get();

        $visitScheduleMeta = $preset === 'os'
            ? $this->resolveFieldVisitScheduleMeta($documents->pluck('id')->all())
            : [];

        $costTotals = $this->resolveCostTotals($documents, (bool) ($filters['detailed'] ?? false));

        $rows = [];
        foreach ($documents as $document) {
            if (($filters['detailed'] ?? false) && $document->items()->exists()) {
                foreach ($document->items as $item) {
                    $rows[] = $this->mapDocumentRow(
                        $document,
                        $item,
                        $costTotals[$document->id] ?? 0,
                        true,
                        $visitScheduleMeta[$document->id] ?? null,
                    );
                }
            } else {
                $rows[] = $this->mapDocumentRow(
                    $document,
                    null,
                    $costTotals[$document->id] ?? 0,
                    false,
                    $visitScheduleMeta[$document->id] ?? null,
                );
            }
        }

        $totalCost = array_sum(array_map(fn (array $r) => (float) str_replace(['.', ','], ['', '.'], (string) ($r['cost'] ?? 0)), $rows));

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => $totalCount,
                'total_value' => $this->formatMoney($totalValue),
                'total_cost' => $this->formatMoney($totalCost),
                'total_profit' => $this->formatMoney($totalValue - $totalCost),
            ],
            $filters,
            ['totalRows' => $totalCount],
        );
    }

    /**
     * @param  Collection<int, CommercialDocument>  $documents
     * @return array<string, float>
     */
    private function resolveCostTotals(Collection $documents, bool $detailed): array
    {
        if ($documents->isEmpty()) {
            return [];
        }

        $items = CommercialDocumentItem::query()
            ->with('product:id,cost_price')
            ->whereIn('commercial_document_id', $documents->pluck('id'))
            ->get()
            ->groupBy('commercial_document_id');

        $totals = [];
        foreach ($documents as $document) {
            $docItems = $items->get($document->id, collect());
            $totals[$document->id] = (float) $docItems->sum(fn (CommercialDocumentItem $item) => (float) ($item->product?->cost_price ?? 0) * (float) $item->quantity);
        }

        return $totals;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  array{next_scheduled_at: ?string, last_visit_status: ?string}|null  $visitMeta
     * @return array<string, mixed>
     */
    private function mapDocumentRow(
        CommercialDocument $document,
        ?CommercialDocumentItem $item,
        float $documentCost,
        bool $detailed,
        ?array $visitMeta = null,
    ): array {
        $customer = $this->partyName($document, 'customer');
        $seller = $this->partyName($document, 'salesperson');
        $itemCost = $detailed && $item
            ? (float) ($item->product?->cost_price ?? 0) * (float) $item->quantity
            : $documentCost;

        $row = [
            'branch' => $document->branch?->name,
            'number' => $document->number,
            'customer' => $customer,
            'issue_date' => $this->formatDate($document->issue_date),
            'issue_time' => $document->entry_at?->format('H:i'),
            'due_at' => $this->formatDate($document->due_at),
            'status' => $document->status,
            'seller' => $seller,
            'subtotal' => $this->formatMoney($document->subtotal),
            'discount' => $this->formatMoney($document->discount),
            'cost' => $this->formatMoney($itemCost),
            'total' => $this->formatMoney($detailed && $item ? $item->total : $document->total),
            'channel' => $document->salesChannel?->name,
            'sales_channel' => $document->salesChannel?->name,
            'type' => $document->type instanceof CommercialDocumentType ? $document->type->label() : $document->type,
            'valid_until' => $this->formatDate($document->valid_until),
            'start_date' => $this->formatDate($document->start_date),
            'end_date' => $this->formatDate($document->end_date),
            'notes' => $document->notes,
            'created_at' => $this->formatDateTime($document->created_at),
            'updated_at' => $this->formatDateTime($document->updated_at),
            'product' => $detailed && $item ? ($item->description ?: $item->product?->name) : null,
            'quantity' => $detailed && $item ? number_format((float) $item->quantity, 4, ',', '.') : null,
        ];

        if ($document->type === CommercialDocumentType::ServiceOrder) {
            $equipments = collect($document->metadata['equipments'] ?? [])
                ->map(fn (array $eq) => trim(($eq['name'] ?? '').' '.($eq['brand'] ?? '').' '.($eq['model'] ?? '')))
                ->filter()
                ->implode('; ');
            $row['equipments'] = $equipments ?: null;
            $row['maintenance_type'] = ServiceOrderMaintenanceType::labelFor(
                $document->metadata['maintenance_type'] ?? null,
            );
            $row['field_activity_type'] = $document->fieldActivityType?->name;
            $row['service_location'] = $this->formatServiceAddress($document->serviceAddress);
            $row['visit_count'] = (int) ($document->visit_count ?? 0);
            $row['open_visits'] = (int) ($document->open_visits ?? 0);
            $row['next_scheduled_at'] = $visitMeta['next_scheduled_at'] ?? null;
            $row['last_visit_status'] = $visitMeta['last_visit_status'] ?? null;
        }

        return $row;
    }

    /**
     * @param  list<string>  $documentIds
     * @return array<string, array{next_scheduled_at: ?string, last_visit_status: ?string}>
     */
    private function resolveFieldVisitScheduleMeta(array $documentIds): array
    {
        if ($documentIds === []) {
            return [];
        }

        $visits = FieldVisit::query()
            ->whereIn('commercial_document_id', $documentIds)
            ->whereNull('archived_at')
            ->orderByDesc('scheduled_at')
            ->get(['id', 'commercial_document_id', 'scheduled_at', 'status']);

        $meta = [];
        foreach ($visits->groupBy('commercial_document_id') as $documentId => $group) {
            $latest = $group->first();
            $next = $group
                ->filter(fn (FieldVisit $visit) => $visit->scheduled_at && $visit->scheduled_at->gte(now()))
                ->sortBy('scheduled_at')
                ->first();

            $meta[$documentId] = [
                'next_scheduled_at' => $next?->scheduled_at
                    ? $this->formatDateTime($next->scheduled_at)
                    : null,
                'last_visit_status' => $latest?->status,
            ];
        }

        return $meta;
    }

    private function formatServiceAddress(?PartnerAddress $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $parts = array_filter([
            trim(($address->street ?? '').' '.($address->number ?? '')),
            $address->city,
            $address->state,
        ]);

        return $parts !== [] ? implode(' — ', $parts) : null;
    }

    private function partyName(CommercialDocument $document, string $role): ?string
    {
        return $document->parties
            ->first(fn (CommercialDocumentParty $party) => $party->role === $role)
            ?->partner
            ?->name;
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private function columnsForPreset(string $preset): array
    {
        return match ($preset) {
            'os' => [
                ['key' => 'branch', 'label' => 'Loja', 'default' => true],
                ['key' => 'number', 'label' => 'Código', 'default' => true],
                ['key' => 'customer', 'label' => 'Cliente', 'default' => true],
                ['key' => 'maintenance_type', 'label' => 'Tipo de O.S.', 'default' => true],
                ['key' => 'issue_date', 'label' => 'Data', 'default' => true],
                ['key' => 'issue_time', 'label' => 'Horário'],
                ['key' => 'due_at', 'label' => 'Previsão entrega', 'default' => true],
                ['key' => 'equipments', 'label' => 'Equipamentos', 'default' => true],
                ['key' => 'status', 'label' => 'Situação', 'default' => true],
                ['key' => 'cost', 'label' => 'Valor custo', 'default' => true],
                ['key' => 'total', 'label' => 'Valor total', 'default' => true],
            ],
            'chamados' => [
                ['key' => 'branch', 'label' => 'Loja', 'default' => true],
                ['key' => 'number', 'label' => 'Nº', 'default' => true],
                ['key' => 'customer', 'label' => 'Cliente', 'default' => true],
                ['key' => 'issue_date', 'label' => 'Data', 'default' => true],
                ['key' => 'status', 'label' => 'Situação', 'default' => true],
                ['key' => 'valid_until', 'label' => 'Validade'],
                ['key' => 'notes', 'label' => 'Observações'],
                ['key' => 'created_at', 'label' => 'Cadastrado em'],
                ['key' => 'total', 'label' => 'Valor'],
                ['key' => 'type', 'label' => 'Tipo'],
            ],
            'orcamentos', 'cotacoes', 'compras', 'locacoes', 'assinaturas', 'contratos_servico', 'propostas', 'negociacoes' => [
                ['key' => 'branch', 'label' => 'Loja', 'default' => true],
                ['key' => 'number', 'label' => 'Nº', 'default' => true],
                ['key' => 'customer', 'label' => 'Cliente', 'default' => true],
                ['key' => 'issue_date', 'label' => 'Data', 'default' => true],
                ['key' => 'status', 'label' => 'Situação', 'default' => true],
                ['key' => 'total', 'label' => 'Valor', 'default' => true],
                ['key' => 'valid_until', 'label' => 'Validade'],
                ['key' => 'start_date', 'label' => 'Início'],
                ['key' => 'end_date', 'label' => 'Fim'],
                ['key' => 'type', 'label' => 'Tipo'],
            ],
            'trocas', 'devolucoes', 'devolucoes_locacao' => [
                ['key' => 'branch', 'label' => 'Loja', 'default' => true],
                ['key' => 'number', 'label' => 'Nº', 'default' => true],
                ['key' => 'customer', 'label' => 'Cliente', 'default' => true],
                ['key' => 'issue_date', 'label' => 'Data', 'default' => true],
                ['key' => 'total', 'label' => 'Valor', 'default' => true],
                ['key' => 'status', 'label' => 'Situação', 'default' => true],
            ],
            'vendas' => [
                ['key' => 'branch', 'label' => 'Loja', 'default' => true],
                ['key' => 'number', 'label' => 'Nº', 'default' => true],
                ['key' => 'customer', 'label' => 'Cliente', 'default' => true],
                ['key' => 'issue_date', 'label' => 'Data', 'default' => true],
                ['key' => 'due_at', 'label' => 'Prazo entrega', 'default' => true],
                ['key' => 'status', 'label' => 'Situação', 'default' => true],
                ['key' => 'cost', 'label' => 'Valor custo', 'default' => true],
                ['key' => 'total', 'label' => 'Valor', 'default' => true],
                ['key' => 'channel', 'label' => 'Canal'],
                ['key' => 'product', 'label' => 'Produto/Serviço'],
                ['key' => 'quantity', 'label' => 'Quantidade'],
            ],
            default => [
                ['key' => 'branch', 'label' => 'Loja', 'default' => true],
                ['key' => 'number', 'label' => 'Nº', 'default' => true],
                ['key' => 'customer', 'label' => 'Cliente', 'default' => true],
                ['key' => 'issue_date', 'label' => 'Data', 'default' => true],
                ['key' => 'issue_time', 'label' => 'Horário'],
                ['key' => 'due_at', 'label' => 'Prazo entrega', 'default' => true],
                ['key' => 'status', 'label' => 'Situação', 'default' => true],
                ['key' => 'cost', 'label' => 'Valor custo', 'default' => true],
                ['key' => 'total', 'label' => 'Valor', 'default' => true],
                ['key' => 'channel', 'label' => 'Canal'],
                ['key' => 'product', 'label' => 'Produto/Serviço'],
                ['key' => 'quantity', 'label' => 'Quantidade'],
            ],
        };
    }
}
