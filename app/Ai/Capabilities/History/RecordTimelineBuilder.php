<?php

namespace App\Ai\Capabilities\History;

use App\Ai\Support\CommercialDocumentScreens;
use App\Enums\CnabOccurrenceEvent;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StatusDefinition;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monta a linha do tempo de um registro a partir de fontes reais do ERP (log de alterações, status, títulos,
 * baixas, estornos, movimentações, manutenções, documentos fiscais e comentários). Nada é inferido pela IA.
 */
class RecordTimelineBuilder
{
    /** @var array<string, array<string, string>> nomes de situação por entidade, carregados uma vez por montagem */
    private array $statusLabels = [];

    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'status' => 'Status',
        'number' => 'Número',
        'issue_date' => 'Data de emissão',
        'start_date' => 'Início',
        'end_date' => 'Fim',
        'due_at' => 'Prazo',
        'valid_until' => 'Validade',
        'subtotal' => 'Subtotal',
        'discount' => 'Desconto',
        'freight_amount' => 'Frete',
        'other_amount' => 'Outros valores',
        'total' => 'Total',
        'price_table_id' => 'Tabela de preços',
        'cost_center_id' => 'Centro de custo',
        'branch_id' => 'Filial',
        'notes' => 'Observações',
        'description' => 'Descrição',
        'amount' => 'Valor',
        'due_date' => 'Vencimento',
        'partner_id' => 'Parceiro',
        'chart_of_account_id' => 'Plano de contas',
        'payment_method_id' => 'Forma de pagamento',
        'interest_amount' => 'Juros',
        'discount_amount' => 'Desconto',
        'paid_amount' => 'Valor pago',
        'condition' => 'Condição',
        'warehouse_id' => 'Depósito',
        'purchase_value' => 'Valor de compra',
        'responsible_user_id' => 'Responsável',
        'location_notes' => 'Localização',
        'sold_at' => 'Vendido em',
        'name' => 'Nome',
        'sale_price' => 'Preço de venda',
        'cost_price' => 'Custo',
        'email' => 'E-mail',
        'phone' => 'Telefone',
        'document' => 'Documento',
    ];

    private const MOVEMENT_LABELS = [
        'shipment' => 'Envio ao cliente',
        'rental_return' => 'Retorno do cliente',
        'inspection' => 'Inspeção',
        'reservation' => 'Reserva',
    ];

    /**
     * @return array{entity_type: string, id: string, title: string, events: list<array<string, mixed>>, omitted: int, sources: list<string>}|null
     */
    public function build(string $entityType, string $id, User $user): ?array
    {
        $timeline = match ($entityType) {
            'commercial_document' => $this->commercialDocument($id, $user),
            'financial_title' => $user->can('financial.titles.view') ? $this->financialTitle($id) : null,
            'partner' => $user->can('partners.view') ? $this->partner($id, $user) : null,
            'product' => $user->can('products.view') ? $this->product($id) : null,
            'asset' => $user->can('products.view') || $user->can('products.equipments.view') ? $this->asset($id) : null,
            'fiscal_document' => $user->can('fiscal.documents.view') ? $this->fiscalDocument($id, $user) : null,
            'billing_cycle' => $user->can('fiscal.billing.invoice') || $user->can('commercial.rentals.view') ? $this->billingCycle($id, $user) : null,
            'field_visit' => $user->can('field.visits.view') ? $this->fieldVisit($id, $user) : null,
            'bank_slip' => $user->can('financial.boletos.view') ? $this->bankSlip($id, $user) : null,
            default => null,
        };

        if ($timeline === null) {
            return null;
        }

        $events = collect($timeline['events'])
            ->filter(fn (array $event) => ! empty($event['at']))
            ->sortBy('at')
            ->values();

        $max = (int) config('ai_capabilities.history_max_events', 200);
        $omitted = max(0, $events->count() - $max);
        $events = $events->slice($omitted)->values();

        return [
            'entity_type' => $entityType,
            'id' => $id,
            'title' => $timeline['title'],
            'events' => $this->withActors($events)->all(),
            'omitted' => $omitted,
            'sources' => $timeline['sources'],
        ];
    }

    /**
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function commercialDocument(string $id, User $user): ?array
    {
        $document = CommercialDocument::query()->find($id);

        if ($document === null || ! $user->can(CommercialDocumentScreens::viewPermission($this->typeValue($document)))) {
            return null;
        }

        $typeLabel = CommercialDocumentType::tryFrom($this->typeValue($document))?->label() ?? 'Documento';
        $events = [$this->event("doc:{$document->id}", $document->created_at, 'created', "Criação do documento ({$typeLabel})", $document->created_by, notes: 'Total na criação: '.$this->money($document->total))];

        $events = [...$events, ...$this->activityEvents(CommercialDocument::class, $document->id, CommercialDocumentType::tryFrom($this->typeValue($document))?->statusEntityType())];

        foreach (DB::table('document_status_intervals')->where('commercial_document_id', $id)->orderBy('entered_at')->get() as $interval) {
            $events[] = $this->event("status:{$interval->id}", $interval->entered_at, 'status', 'Status: '.$this->statusLabel($interval->status, CommercialDocumentType::tryFrom($this->typeValue($document))?->statusEntityType()), $interval->entered_by_user_id);
        }

        $events = [...$events, ...$this->titleEvents(DB::table('financial_titles')->whereNull('deleted_at')->where('commercial_document_id', $id), $user)];

        $movements = DB::table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('origin_document_id', $id)
            ->whereIn('type', array_keys(self::MOVEMENT_LABELS))
            ->get(['id', 'type', 'status', 'number', 'occurred_at', 'created_at', 'created_by']);

        foreach ($movements as $movement) {
            $events[] = $this->event("mov:{$movement->id}", $movement->occurred_at ?? $movement->created_at, 'operation', self::MOVEMENT_LABELS[$movement->type].($movement->number ? " {$movement->number}" : ''), $movement->created_by, notes: 'Situação: '.$this->statusLabel($movement->status, CommercialDocumentType::tryFrom($movement->type)?->statusEntityType()));
        }

        foreach (DB::table('maintenances')->where('commercial_document_id', $id)->get() as $maintenance) {
            $events[] = $this->event("mnt:{$maintenance->id}", $maintenance->started_at ?? $maintenance->created_at, 'maintenance', 'Manutenção aberta', null, notes: trim($maintenance->description.' · '.$this->statusLabel($maintenance->status), ' ·'), amount: $maintenance->cost !== null ? (float) $maintenance->cost : null, records: [['entity_type' => 'asset', 'id' => $maintenance->asset_id]]);
        }

        foreach (DB::table('substitutions')->where('commercial_document_id', $id)->get() as $substitution) {
            $events[] = $this->event("sub:{$substitution->id}", $substitution->substituted_at ?? $substitution->created_at, 'operation', 'Substituição de equipamento', null, notes: $substitution->reason, records: array_values(array_filter([
                $substitution->original_asset_id ? ['entity_type' => 'asset', 'id' => $substitution->original_asset_id] : null,
                $substitution->replacement_asset_id ? ['entity_type' => 'asset', 'id' => $substitution->replacement_asset_id] : null,
            ])));
        }

        if ($user->can('fiscal.documents.view')) {
            $fiscal = DB::table('fiscal_documents')->whereNull('deleted_at')->where('commercial_document_id', $id)->get(['id', 'type', 'number', 'status', 'created_at', 'authorized_at', 'total']);

            foreach ($fiscal as $document) {
                $label = strtoupper((string) $document->type).($document->number ? " {$document->number}" : '');
                $events[] = $this->event("fis:{$document->id}", $document->created_at, 'fiscal', "Documento fiscal {$label} criado", null, amount: (float) $document->total, records: [['entity_type' => 'fiscal_document', 'id' => $document->id]]);

                if ($document->authorized_at) {
                    $events[] = $this->event("fisauth:{$document->id}", $document->authorized_at, 'fiscal', "Documento fiscal {$label} autorizado", null, records: [['entity_type' => 'fiscal_document', 'id' => $document->id]]);
                }
            }

            foreach (DB::table('fiscal_document_events')->whereIn('fiscal_document_id', $fiscal->pluck('id'))->get(['id', 'event_type', 'status', 'created_at']) as $fiscalEvent) {
                $events[] = $this->event("fisev:{$fiscalEvent->id}", $fiscalEvent->created_at, 'fiscal', "Evento fiscal: {$fiscalEvent->event_type}", null, notes: $fiscalEvent->status);
            }
        }

        return [
            'title' => trim("{$typeLabel} {$document->number}"),
            'events' => $events,
            'sources' => ['log de alterações', 'mudanças de status', 'títulos, baixas e estornos', 'envios, retornos e inspeções', 'manutenções e substituições', 'documentos fiscais'],
        ];
    }

    /**
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function financialTitle(string $id): ?array
    {
        $title = FinancialTitle::query()->find($id);

        if ($title === null) {
            return null;
        }

        $events = $this->titleEvents(DB::table('financial_titles')->where('id', $id), null);

        return [
            'title' => trim(($title->description ?: 'Título').' · '.$this->money($title->amount)),
            'events' => [...$events, ...$this->activityEvents(FinancialTitle::class, $id, EntityType::FinancialTitle)],
            'sources' => ['log de alterações', 'baixas', 'estornos'],
        ];
    }

    /**
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function partner(string $id, User $user): ?array
    {
        $partner = Partner::query()->find($id);

        if ($partner === null) {
            return null;
        }

        $events = [$this->event("partner:{$id}", $partner->created_at, 'created', 'Cadastro criado', null)];
        $events = [...$events, ...$this->activityEvents(Partner::class, $id, EntityType::Partner)];

        foreach (DB::table('comments')->where('commentable_type', Partner::class)->where('commentable_id', $id)->get() as $comment) {
            $events[] = $this->event("cmt:{$comment->id}", $comment->created_at, 'comment', 'Comentário', $comment->user_id, notes: $comment->body, actorName: $comment->user_name);
        }

        $documents = DB::table('commercial_documents')
            ->join('commercial_document_parties', 'commercial_document_parties.commercial_document_id', '=', 'commercial_documents.id')
            ->whereNull('commercial_documents.deleted_at')
            ->where('commercial_document_parties.partner_id', $id)
            ->whereIn('commercial_documents.type', CommercialDocumentScreens::types())
            ->orderByDesc('commercial_documents.created_at')
            ->limit(60)
            ->get(['commercial_documents.id', 'commercial_documents.type', 'commercial_documents.number', 'commercial_documents.status', 'commercial_documents.total', 'commercial_documents.created_at', 'commercial_documents.created_by']);

        foreach ($documents->unique('id') as $document) {
            if (! $user->can(CommercialDocumentScreens::viewPermission($document->type))) {
                continue;
            }

            $label = CommercialDocumentType::tryFrom($document->type)?->label() ?? 'Documento';
            $events[] = $this->event("doc:{$document->id}", $document->created_at, 'document', "{$label} {$document->number}", $document->created_by, notes: 'Situação atual: '.$this->statusLabel($document->status, CommercialDocumentType::tryFrom($document->type)?->statusEntityType()), amount: (float) $document->total, records: [['entity_type' => 'commercial_document', 'id' => $document->id]]);
        }

        return [
            'title' => (string) $partner->name,
            'events' => $events,
            'sources' => ['log de alterações do cadastro', 'comentários', 'documentos comerciais (últimos 60)'],
        ];
    }

    /**
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function product(string $id): ?array
    {
        $product = Product::query()->find($id);

        if ($product === null) {
            return null;
        }

        $events = [$this->event("product:{$id}", $product->created_at, 'created', 'Produto cadastrado', null)];
        $events = [...$events, ...$this->activityEvents(Product::class, $id, EntityType::Product)];
        $assetIds = DB::table('assets')->where('product_id', $id)->pluck('id');

        foreach (DB::table('activity_log')->where('subject_type', Asset::class)->whereIn('subject_id', $assetIds)->where('event', 'updated')->orderByDesc('created_at')->limit(60)->get() as $activity) {
            $events[] = $this->activityEvent($activity, 'Equipamento alterado', [['entity_type' => 'asset', 'id' => $activity->subject_id]], EntityType::Asset);
        }

        $movements = DB::table('stock_movements')->where('product_id', $id)->orderByDesc('created_at')->limit(80)->get(['id', 'type', 'quantity', 'balance_after', 'notes', 'user_id', 'created_at', 'asset_id']);

        foreach ($movements as $movement) {
            $events[] = $this->event("stk:{$movement->id}", $movement->created_at, 'stock', "Movimento de estoque: {$movement->type}", $movement->user_id, changes: [['field' => 'quantity', 'label' => 'Quantidade', 'from' => null, 'to' => (float) $movement->quantity], ['field' => 'balance_after', 'label' => 'Saldo após', 'from' => null, 'to' => $movement->balance_after !== null ? (float) $movement->balance_after : null]], notes: $movement->notes);
        }

        foreach (DB::table('maintenances')->whereIn('asset_id', $assetIds)->get() as $maintenance) {
            $events[] = $this->event("mnt:{$maintenance->id}", $maintenance->started_at ?? $maintenance->created_at, 'maintenance', 'Manutenção', null, notes: trim($maintenance->description.' · '.$this->statusLabel($maintenance->status), ' ·'), amount: $maintenance->cost !== null ? (float) $maintenance->cost : null, records: [['entity_type' => 'asset', 'id' => $maintenance->asset_id]]);
        }

        return [
            'title' => (string) $product->name,
            'events' => $events,
            'sources' => ['log de alterações do produto e dos equipamentos', 'movimentações de estoque (últimas 80)', 'manutenções'],
        ];
    }

    /**
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function asset(string $id): ?array
    {
        $asset = DB::table('assets')
            ->leftJoin('products', 'products.id', '=', 'assets.product_id')
            ->whereNull('assets.deleted_at')
            ->where('assets.id', $id)
            ->first(['assets.id', 'assets.serial_number', 'assets.asset_tag', 'assets.purchased_at', 'assets.purchase_value', 'assets.created_at', 'products.name as product_name']);

        if ($asset === null) {
            return null;
        }

        $events = [$this->event("asset:{$id}", $asset->purchased_at ?? $asset->created_at, 'created', 'Equipamento cadastrado', null, amount: $asset->purchase_value !== null ? (float) $asset->purchase_value : null)];
        $events = [...$events, ...$this->activityEvents(Asset::class, $id, EntityType::Asset)];

        foreach (DB::table('stock_movements')->where('asset_id', $id)->orderByDesc('created_at')->limit(80)->get(['id', 'type', 'quantity', 'notes', 'user_id', 'created_at']) as $movement) {
            $events[] = $this->event("stk:{$movement->id}", $movement->created_at, 'stock', "Movimento de estoque: {$movement->type}", $movement->user_id, notes: $movement->notes);
        }

        foreach (DB::table('maintenances')->where('asset_id', $id)->get() as $maintenance) {
            $events[] = $this->event("mnt:{$maintenance->id}", $maintenance->started_at ?? $maintenance->created_at, 'maintenance', 'Manutenção', null, notes: trim($maintenance->description.' · '.$this->statusLabel($maintenance->status), ' ·'), amount: $maintenance->cost !== null ? (float) $maintenance->cost : null);

            if ($maintenance->completed_at) {
                $events[] = $this->event("mntc:{$maintenance->id}", $maintenance->completed_at, 'maintenance', 'Manutenção concluída', null);
            }
        }

        $movements = DB::table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('asset_id', $id)
            ->whereIn('type', array_keys(self::MOVEMENT_LABELS))
            ->orderByDesc('created_at')
            ->limit(60)
            ->get(['id', 'type', 'status', 'number', 'occurred_at', 'created_at', 'created_by', 'origin_document_id']);

        foreach ($movements as $movement) {
            $events[] = $this->event("mov:{$movement->id}", $movement->occurred_at ?? $movement->created_at, 'operation', self::MOVEMENT_LABELS[$movement->type].($movement->number ? " {$movement->number}" : ''), $movement->created_by, notes: 'Situação: '.$this->statusLabel($movement->status, CommercialDocumentType::tryFrom($movement->type)?->statusEntityType()), records: $movement->origin_document_id ? [['entity_type' => 'commercial_document', 'id' => $movement->origin_document_id]] : []);
        }

        foreach (DB::table('substitutions')->where('original_asset_id', $id)->orWhere('replacement_asset_id', $id)->get() as $substitution) {
            $events[] = $this->event("sub:{$substitution->id}", $substitution->substituted_at ?? $substitution->created_at, 'operation', $substitution->original_asset_id === $id ? 'Substituído por outro equipamento' : 'Entrou como substituto', null, notes: $substitution->reason, records: [['entity_type' => 'commercial_document', 'id' => $substitution->commercial_document_id]]);
        }

        return [
            'title' => trim(($asset->product_name ?? 'Equipamento').' · '.($asset->asset_tag ?: $asset->serial_number ?: 'sem identificação'), ' ·'),
            'events' => $events,
            'sources' => ['log de alterações do equipamento', 'movimentações de estoque (últimas 80)', 'manutenções', 'envios, retornos, reservas e inspeções (últimos 60)', 'substituições'],
        ];
    }

    /**
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function fiscalDocument(string $id, User $user): ?array
    {
        $document = DB::table('fiscal_documents')->whereNull('deleted_at')->where('id', $id)
            ->first(['id', 'type', 'number', 'series', 'status', 'status_message', 'total', 'commercial_document_id', 'billing_cycle_id', 'authorized_at', 'protocol', 'created_at']);

        if ($document === null) {
            return null;
        }

        $label = strtoupper((string) $document->type).' '.($document->number ?: 'sem número');
        $origin = $document->commercial_document_id ? [['entity_type' => 'commercial_document', 'id' => $document->commercial_document_id]] : [];
        $events = [$this->event("fis:{$id}", $document->created_at, 'created', "Documento fiscal criado ({$label})", null, notes: 'Situação atual: '.$this->statusLabel($document->status, EntityType::FiscalDocument).($document->status_message ? " · {$document->status_message}" : ''), amount: (float) $document->total, records: $origin)];

        if ($document->authorized_at) {
            $events[] = $this->event("fisauth:{$id}", $document->authorized_at, 'fiscal', 'Autorizado pelo fisco', null, notes: $document->protocol ? "Protocolo {$document->protocol}" : null);
        }

        foreach (DB::table('fiscal_document_events')->where('fiscal_document_id', $id)->orderBy('created_at')->get(['id', 'event_type', 'status', 'protocol', 'created_at']) as $fiscalEvent) {
            $events[] = $this->event("fisev:{$fiscalEvent->id}", $fiscalEvent->created_at, 'fiscal', "Evento fiscal: {$fiscalEvent->event_type}", null, notes: trim(($fiscalEvent->status ?? '').($fiscalEvent->protocol ? " · protocolo {$fiscalEvent->protocol}" : ''), ' ·'));
        }

        $events = [...$events, ...$this->titleEvents(DB::table('financial_titles')->whereNull('deleted_at')->where('fiscal_document_id', $id), $user)];

        return [
            'title' => $label,
            'events' => $events,
            'sources' => ['documento fiscal', 'eventos fiscais (cancelamento, carta de correção, retransmissões)', 'títulos gerados, baixas e estornos'],
        ];
    }

    /**
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function billingCycle(string $id, User $user): ?array
    {
        $cycle = DB::table('billing_cycles')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'billing_cycles.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->where('billing_cycles.id', $id)
            ->first(['billing_cycles.*', 'commercial_documents.number as document_number']);

        if ($cycle === null) {
            return null;
        }

        $document = [['entity_type' => 'commercial_document', 'id' => $cycle->commercial_document_id]];
        $events = [
            $this->event("cyc:{$id}", $cycle->created_at, 'created', "Ciclo {$cycle->cycle_number} criado", null, notes: 'Período '.Carbon::parse($cycle->period_start)->format('d/m/Y').' a '.Carbon::parse($cycle->period_end)->format('d/m/Y').' · situação atual: '.$this->statusLabel($cycle->status, EntityType::BillingCycle), amount: (float) $cycle->amount, records: $document),
        ];

        if ($user->can('fiscal.documents.view')) {
            foreach (DB::table('fiscal_documents')->whereNull('deleted_at')->where('billing_cycle_id', $id)->get(['id', 'type', 'number', 'status', 'total', 'created_at']) as $fiscal) {
                $events[] = $this->event("fis:{$fiscal->id}", $fiscal->created_at, 'fiscal', strtoupper((string) $fiscal->type).' '.($fiscal->number ?: 'sem número').' emitido', null, notes: 'Situação: '.$this->statusLabel($fiscal->status, EntityType::FiscalDocument), amount: (float) $fiscal->total, records: [['entity_type' => 'fiscal_document', 'id' => $fiscal->id]]);
            }
        }

        $events = [...$events, ...$this->titleEvents(DB::table('financial_titles')->whereNull('deleted_at')->where('billing_cycle_id', $id), $user)];

        return [
            'title' => "Locação {$cycle->document_number} · ciclo {$cycle->cycle_number}",
            'events' => $events,
            'sources' => ['ciclo de faturamento', 'documentos fiscais do ciclo', 'títulos gerados, baixas e estornos'],
        ];
    }

    /**
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function fieldVisit(string $id, User $user): ?array
    {
        $visit = DB::table('field_visits')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'field_visits.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->where('field_visits.id', $id)
            ->first(['field_visits.*', 'commercial_documents.number as order_number']);

        if ($visit === null) {
            return null;
        }

        $order = [['entity_type' => 'commercial_document', 'id' => $visit->commercial_document_id]];
        $events = [$this->event("vis:{$id}", $visit->created_at, 'created', 'Visita criada', null, notes: $visit->scheduled_at ? 'Agendada para '.Carbon::parse($visit->scheduled_at)->format('d/m/Y H:i') : null, records: $order)];

        $statusEvents = DB::table('field_visit_status_events')
            ->leftJoin('tenant_members', 'tenant_members.id', '=', 'field_visit_status_events.tenant_member_id')
            ->leftJoin('field_technicians', 'field_technicians.id', '=', 'field_visit_status_events.field_technician_id')
            ->leftJoin('partners', 'partners.id', '=', 'field_technicians.partner_id')
            ->where('field_visit_status_events.field_visit_id', $id)
            ->orderBy('field_visit_status_events.created_at')
            ->get(['field_visit_status_events.id', 'field_visit_status_events.from_status', 'field_visit_status_events.to_status', 'field_visit_status_events.distance_to_site_meters', 'field_visit_status_events.created_at', 'tenant_members.name as member_name', 'partners.name as technician_name']);

        foreach ($statusEvents as $statusEvent) {
            $distance = $statusEvent->distance_to_site_meters !== null ? 'a '.number_format((float) $statusEvent->distance_to_site_meters, 0, ',', '.').' m do local' : null;
            $events[] = $this->event("vst:{$statusEvent->id}", $statusEvent->created_at, 'status', 'Status: '.$this->statusLabel($statusEvent->to_status, EntityType::FieldVisit), null, changes: [['field' => 'status', 'label' => 'Status', 'from' => $this->statusLabel($statusEvent->from_status, EntityType::FieldVisit), 'to' => $this->statusLabel($statusEvent->to_status, EntityType::FieldVisit)]], notes: $distance, actorName: $statusEvent->technician_name ?? $statusEvent->member_name);
        }

        if ($visit->impediment_notes) {
            $events[] = $this->event("vimp:{$id}", $visit->updated_at, 'comment', 'Impedimento registrado', null, notes: $visit->impediment_notes);
        }

        if ($visit->signed_at) {
            $events[] = $this->event("vsig:{$id}", $visit->signed_at, 'document', 'Cliente assinou o atendimento', null);
        }

        foreach (DB::table('field_form_submissions')->leftJoin('field_form_templates', 'field_form_templates.id', '=', 'field_form_submissions.field_form_template_id')->where('field_form_submissions.field_visit_id', $id)->get(['field_form_submissions.id', 'field_form_submissions.created_at', 'field_form_templates.name']) as $submission) {
            $events[] = $this->event("vform:{$submission->id}", $submission->created_at, 'document', 'Formulário enviado: '.($submission->name ?? 'formulário'), null);
        }

        if ($user->can('field.expenses.view')) {
            foreach (DB::table('field_expenses')->where('field_visit_id', $id)->get(['id', 'description', 'amount', 'status', 'created_at']) as $expense) {
                $events[] = $this->event("vexp:{$expense->id}", $expense->created_at, 'financial', 'Despesa lançada', null, notes: trim(($expense->description ?? '').' · '.$this->statusLabel($expense->status, EntityType::FieldExpense), ' ·'), amount: (float) $expense->amount, records: [['entity_type' => 'field_expense', 'id' => $expense->id]]);
            }
        }

        return [
            'title' => trim(($visit->order_number ? "O.S. {$visit->order_number} · " : '').'visita #'.$visit->sequence),
            'events' => $events,
            'sources' => ['visita de campo', 'mudanças de status (com técnico e distância do local)', 'formulários enviados', 'despesas', 'assinatura do cliente'],
        ];
    }

    /**
     * Boleto: emissão, ocorrências de remessa e retorno do banco (CNAB) e baixas do título.
     *
     * @return array{title: string, events: list<array<string, mixed>>, sources: list<string>}|null
     */
    private function bankSlip(string $id, User $user): ?array
    {
        $slip = DB::table('bank_slips')
            ->join('financial_titles', 'financial_titles.id', '=', 'bank_slips.financial_title_id')
            ->whereNull('financial_titles.deleted_at')
            ->where('bank_slips.id', $id)
            ->first(['bank_slips.*', 'financial_titles.description as title_description', 'financial_titles.amount as title_amount']);

        if ($slip === null) {
            return null;
        }

        $title = [['entity_type' => 'financial_title', 'id' => $slip->financial_title_id]];
        $events = [
            $this->event("slip:{$id}", $slip->created_at, 'created', "Boleto {$slip->our_number} emitido", null, notes: 'Situação atual: '.$this->statusLabel($slip->status, EntityType::BankSlip), amount: (float) $slip->title_amount, records: $title),
        ];

        $occurrences = DB::table('cnab_occurrences')
            ->leftJoin('cnab_files', 'cnab_files.id', '=', 'cnab_occurrences.cnab_file_id')
            ->where(fn ($query) => $query->where('cnab_occurrences.bank_slip_id', $id)
                ->orWhere(fn ($inner) => $inner->whereNull('cnab_occurrences.bank_slip_id')->where('cnab_occurrences.financial_title_id', $slip->financial_title_id)))
            ->orderBy('cnab_occurrences.created_at')
            ->get(['cnab_occurrences.*', 'cnab_files.original_name']);

        foreach ($occurrences as $occurrence) {
            $reasons = collect(json_decode((string) ($occurrence->reasons ?? '[]'), true) ?: [])->flatten()->filter()->implode('; ');
            $extras = collect([
                'juros' => $occurrence->interest_amount,
                'multa' => $occurrence->fine_amount,
                'desconto' => $occurrence->discount_amount,
            ])->filter(fn ($value) => $value !== null && (float) $value > 0)
                ->map(fn ($value, $label) => "{$label} {$this->money($value)}")
                ->implode(', ');

            $events[] = $this->event(
                "cnab:{$occurrence->id}",
                $occurrence->processed_at ?? $occurrence->created_at,
                'status',
                ($occurrence->direction === 'remittance' ? 'Remessa ao banco: ' : 'Retorno do banco: ').(CnabOccurrenceEvent::tryFrom((string) $occurrence->event)?->label() ?? $occurrence->event),
                null,
                notes: trim(implode(' · ', array_filter([$occurrence->original_name ? "arquivo {$occurrence->original_name}" : null, $extras ?: null, $reasons ?: null]))) ?: null,
                amount: $occurrence->paid_amount !== null ? (float) $occurrence->paid_amount : null,
            );
        }

        $events = [...$events, ...$this->titleEvents(DB::table('financial_titles')->where('id', $slip->financial_title_id), $user)];

        return [
            'title' => "Boleto {$slip->our_number}".($slip->title_description ? " · {$slip->title_description}" : ''),
            'events' => $events,
            'sources' => ['boleto', 'ocorrências de remessa e retorno do banco (CNAB)', 'título, baixas e estornos'],
        ];
    }

    /**
     * Títulos (criação), baixas e estornos.
     *
     * @return list<array<string, mixed>>
     */
    private function titleEvents($titlesQuery, ?User $user): array
    {
        if ($user !== null && ! $user->can('financial.titles.view')) {
            return [];
        }

        $titles = $titlesQuery->get(['id', 'type', 'description', 'amount', 'due_date', 'created_at']);
        $events = [];

        foreach ($titles as $title) {
            $events[] = $this->event("tit:{$title->id}", $title->created_at, 'financial', ($title->type === 'payable' ? 'Título a pagar' : 'Título a receber').' gerado', null, notes: ($title->description ?: '').' · venc. '.Carbon::parse($title->due_date)->format('d/m/Y'), amount: (float) $title->amount, records: [['entity_type' => 'financial_title', 'id' => $title->id]]);
        }

        $settlements = DB::table('financial_settlements')->whereIn('financial_title_id', $titles->pluck('id'))->get(['id', 'financial_title_id', 'amount', 'settled_at', 'notes', 'created_by']);

        foreach ($settlements as $settlement) {
            $events[] = $this->event("set:{$settlement->id}", $settlement->settled_at, 'financial', 'Baixa registrada', $settlement->created_by, notes: $settlement->notes, amount: (float) $settlement->amount, records: [['entity_type' => 'financial_title', 'id' => $settlement->financial_title_id]]);
        }

        foreach (DB::table('financial_settlement_reversals')->whereIn('financial_settlement_id', $settlements->pluck('id'))->get() as $reversal) {
            $events[] = $this->event("rev:{$reversal->id}", $reversal->reversed_at, 'financial', 'Baixa estornada', $reversal->reversed_by, notes: $reversal->reason);
        }

        return $events;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activityEvents(string $subjectType, string $subjectId, ?EntityType $statusEntity = null): array
    {
        return DB::table('activity_log')
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->whereIn('event', ['updated', 'deleted', 'restored'])
            ->orderBy('created_at')
            ->limit(150)
            ->get()
            ->map(fn ($activity) => $this->activityEvent($activity, match ($activity->event) {
                'deleted' => 'Registro excluído',
                'restored' => 'Registro restaurado',
                default => 'Alteração',
            }, statusEntity: $statusEntity))
            ->all();
    }

    /**
     * @param  list<array{entity_type: string, id: string}>  $records
     * @return array<string, mixed>
     */
    private function activityEvent(object $activity, string $title, array $records = [], ?EntityType $statusEntity = null): array
    {
        $payload = json_decode((string) ($activity->attribute_changes ?? ''), true) ?: [];
        $new = is_array($payload['attributes'] ?? null) ? $payload['attributes'] : [];
        $old = is_array($payload['old'] ?? null) ? $payload['old'] : [];
        $changes = [];

        foreach ($new as $field => $value) {
            $changes[] = [
                'field' => (string) $field,
                'label' => self::FIELD_LABELS[$field] ?? (string) $field,
                'from' => $this->scalar($field === 'status' ? $this->statusLabel($old[$field] ?? null, $statusEntity) : ($old[$field] ?? null)),
                'to' => $this->scalar($field === 'status' ? $this->statusLabel($value, $statusEntity) : $value),
            ];
        }

        return $this->event("act:{$activity->id}", $activity->created_at, 'change', $title, $activity->causer_id, changes: array_slice($changes, 0, 12), records: $records);
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     * @param  list<array{entity_type: string, id: string}>  $records
     * @return array<string, mixed>
     */
    private function event(string $id, mixed $at, string $kind, string $title, ?string $actorId, array $changes = [], ?string $notes = null, ?float $amount = null, array $records = [], ?string $actorName = null): array
    {
        return array_filter([
            'id' => $id,
            'at' => $at ? Carbon::parse($at)->toIso8601String() : null,
            'kind' => $kind,
            'title' => mb_substr($title, 0, 160),
            'actor_id' => $actorId,
            'actor' => $actorName,
            'changes' => $changes ?: null,
            'notes' => $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 300) : null,
            'amount' => $amount,
            'records' => $records ?: null,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $events
     * @return Collection<int, array<string, mixed>>
     */
    private function withActors(Collection $events): Collection
    {
        $names = User::query()
            ->whereIn('id', $events->pluck('actor_id')->filter()->unique()->values()->all())
            ->pluck('name', 'id');

        return $events->map(function (array $event) use ($names) {
            if (! isset($event['actor']) && isset($event['actor_id'])) {
                $event['actor'] = $names[$event['actor_id']] ?? null;
            }

            unset($event['actor_id']);

            return array_filter($event, fn ($value) => $value !== null);
        });
    }

    /**
     * Nome da situação cadastrado em Status para a entidade; sem entidade com catálogo
     * (ex.: manutenção), fica a própria chave legível.
     */
    private function statusLabel(mixed $status, ?EntityType $entity = null): ?string
    {
        if ($status === null || $status === '') {
            return null;
        }

        $key = $status instanceof \BackedEnum ? (string) $status->value : (string) $status;

        if ($entity !== null) {
            $this->statusLabels[$entity->value] ??= StatusDefinition::query()
                ->where('entity_type', $entity->value)
                ->pluck('label', 'key')
                ->all();

            if (isset($this->statusLabels[$entity->value][$key])) {
                return (string) $this->statusLabels[$entity->value][$key];
            }
        }

        return str_replace('_', ' ', $key);
    }

    private function typeValue(CommercialDocument $document): string
    {
        return $document->type instanceof CommercialDocumentType ? $document->type->value : (string) $document->type;
    }

    private function scalar(mixed $value): string|int|float|bool|null
    {
        if (is_array($value) || is_object($value)) {
            return mb_substr(json_encode($value, JSON_UNESCAPED_UNICODE) ?: '', 0, 120);
        }

        return is_string($value) ? mb_substr($value, 0, 160) : $value;
    }

    private function money(mixed $value): string
    {
        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }
}
