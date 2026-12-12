<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Automation\Catalog\DefaultAgentsCatalog;
use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Enums\StockMovementType;
use App\Enums\TicketOccurrenceType;
use App\Models\Agent;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\TicketOccurrence;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Automation\CatalogAgentFactResult;
use App\Support\ProductStockRules;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

final class CatalogAgentFactsResolver
{
    private const SAMPLE_LIMIT = 5;

    /** @var list<string> */
    private const OPEN_COMMERCIAL = ['draft', 'open', 'pending', 'sent', 'negotiating'];

    /** @var list<string> */
    private const OPEN_SERVICE_ORDERS = ['open', 'in_progress', 'waiting_parts'];

    /** @var list<string> */
    private const OPEN_TICKETS = ['open', 'in_progress', 'waiting'];

    /** @var list<string> */
    private const OPEN_FINANCIAL = ['open', 'partial'];

    public function supports(string $catalogKey): bool
    {
        return array_key_exists($catalogKey, DefaultAgentsCatalog::agents());
    }

    public function resolveForAgent(
        Agent $agent,
        ?CommercialDocument $document = null,
        ?FinancialTitle $financialTitle = null,
        ?FiscalDocument $fiscalDocument = null,
    ): ?CatalogAgentFactResult {
        $key = (string) ($agent->catalog_key ?? '');
        if ($key === '' || ! $this->supports($key)) {
            return null;
        }

        return $this->resolve($key, $document, $financialTitle, $fiscalDocument);
    }

    public function resolve(
        string $catalogKey,
        ?CommercialDocument $document = null,
        ?FinancialTitle $financialTitle = null,
        ?FiscalDocument $fiscalDocument = null,
    ): CatalogAgentFactResult {
        return match ($catalogKey) {
            'chamado-sem-atualizacao' => $this->chamadoSemAtualizacao($document),
            'orcamento-sem-retorno' => $this->orcamentoSemRetorno($document),
            'venda-sem-faturamento' => $this->vendaSemFaturamento($document),
            'envio-pendente' => $this->envioPendente($document),
            'reserva-sem-movimento' => $this->reservaSemMovimento($document),
            'vistoria-aberta' => $this->vistoriaAberta($document),
            'pagar-vencendo' => $this->pagarVencendo($financialTitle),
            'receber-sem-baixa' => $this->receberSemBaixa($financialTitle),
            'nota-rascunho-antiga' => $this->notaRascunhoAntiga($fiscalDocument),
            'locacao-sem-nf' => $this->locacaoSemNf($document),
            'os-campo-pendente' => $this->osCampoPendente($document),
            'estoque-minimo' => $this->estoqueMinimo(),
            'transferencia-pendente' => $this->transferenciaPendente(),
            'parceiro-incompleto' => $this->parceiroIncompleto(),
            'produto-sem-dado-fiscal' => $this->produtoSemDadoFiscal(),
            'resumo-manha' => $this->resumoManha(),
            'cobrador' => $this->cobrador($financialTitle),
            'locacao-fim' => $this->locacaoFim($document),
            'chamados-sem-responsavel' => $this->chamadosSemResponsavel($document),
            'nota-rejeitada' => $this->notaRejeitada($fiscalDocument, $document),
            'conferente-vendas' => $this->conferenteVendas($document),
            'expedidor' => $this->expedidor($document),
            'retorno-vistoria' => $this->retornoVistoria($document),
            default => throw new \InvalidArgumentException("Provedor de fatos ausente para catalog_key: {$catalogKey}"),
        };
    }

    private function chamadoSemAtualizacao(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Ticket) {
            $document->loadMissing(['parties.partner', 'ticketDetails']);

            if (! in_array((string) $document->status, self::OPEN_TICKETS, true)) {
                return $this->result(
                    0,
                    [],
                    "Chamado {$document->number}: situação «{$document->status}» não entra na varredura de chamados abertos.",
                    [],
                );
            }

            $lastInteraction = $this->lastTicketInteractionAt($document);
            $days = (int) $lastInteraction->diffInDays(now());
            $row = [
                'number' => $document->number ?? '—',
                'partner' => $this->customerLabel($document),
                'assignee' => $this->assigneeLabel($document->ticketDetails?->assigned_to),
                'days_idle' => $days,
            ];
            $cutoff = now()->subDays(7);

            if ($lastInteraction->gt($cutoff)) {
                return $this->result(
                    0,
                    [$row],
                    "Chamado {$row['number']}: {$days} dia(s) sem interação (abaixo do limite de 7 dias para alerta).",
                    $this->identifiersFromRows([$row]),
                );
            }

            $text = "Chamado {$row['number']}: cliente {$row['partner']}, responsável {$row['assignee']}, {$days} dia(s) sem interação na timeline.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $cutoff = now()->subDays(7);
        $query = $this->idleTicketsQuery($cutoff);
        $count = (clone $query)->count();
        $samples = (clone $query)
            ->with(['parties.partner', 'ticketDetails'])
            ->orderByDesc('updated_at')
            ->limit(self::SAMPLE_LIMIT)
            ->get();

        $rows = $samples->map(function (CommercialDocument $ticket) {
            $days = (int) $this->lastTicketInteractionAt($ticket)->diffInDays(now());

            return [
                'number' => $ticket->number ?? '—',
                'partner' => $this->customerLabel($ticket),
                'assignee' => $this->assigneeLabel($ticket->ticketDetails?->assigned_to),
                'days_idle' => $days,
            ];
        })->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhum chamado aberto sem interação há mais de 7 dias.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['partner']}, {$row['assignee']}, {$row['days_idle']}d)");
        $text = $count === 1
            ? "1 chamado aberto sem interação há mais de 7 dias.{$examples}"
            : "{$count} chamados abertos sem interação há mais de 7 dias.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function orcamentoSemRetorno(?CommercialDocument $document): CatalogAgentFactResult
    {
        $cutoff = now()->subDays(7);
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Quotation) {
            $days = (int) Carbon::parse($document->created_at)->diffInDays(now());
            $row = [
                'number' => $document->number ?? '—',
                'partner' => $this->customerLabel($document),
                'days_idle' => $days,
            ];
            $text = "Orçamento {$row['number']}: cliente {$row['partner']}, {$days} dia(s) sem retorno.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Quotation)
            ->whereIn('status', self::OPEN_COMMERCIAL)
            ->where('created_at', '<=', $cutoff);
        $count = (clone $query)->count();
        $rows = $this->mapCommercialSamples($query, fn (CommercialDocument $doc) => [
            'number' => $doc->number ?? '—',
            'partner' => $this->customerLabel($doc),
            'days_idle' => (int) Carbon::parse($doc->created_at)->diffInDays(now()),
        ]);

        if ($count === 0) {
            return $this->result(0, [], 'Nenhum orçamento aberto sem retorno há mais de 7 dias.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['partner']}, {$row['days_idle']}d)");
        $text = $count === 1
            ? "1 orçamento sem retorno há mais de 7 dias.{$examples}"
            : "{$count} orçamentos sem retorno há mais de 7 dias.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function vendaSemFaturamento(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Sale) {
            $days = (int) Carbon::parse($document->updated_at)->diffInDays(now());
            $row = [
                'number' => $document->number ?? '—',
                'partner' => $this->customerLabel($document),
                'total' => (float) $document->total,
                'days_since_approval' => $days,
            ];
            $text = "Venda {$row['number']}: cliente {$row['partner']}, R$ ".number_format((float) $row['total'], 2, ',', '.').", {$days} dia(s) desde aprovação sem título a receber.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->where('status', 'approved')
            ->whereDoesntHave('financialTitles', fn (Builder $q) => $q->where('type', 'receivable'));
        $count = (clone $query)->count();
        $rows = $this->mapCommercialSamples($query, fn (CommercialDocument $doc) => [
            'number' => $doc->number ?? '—',
            'partner' => $this->customerLabel($doc),
            'total' => (float) $doc->total,
            'days_since_approval' => (int) Carbon::parse($doc->updated_at)->diffInDays(now()),
        ]);

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma venda aprovada pendente de título a receber.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['partner']})");
        $text = $count === 1
            ? "1 venda aprovada sem título a receber.{$examples}"
            : "{$count} vendas aprovadas sem título a receber.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function envioPendente(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Shipment) {
            $document->loadMissing(['originDocument.parties.partner', 'branch']);
            $row = [
                'number' => $document->number ?? '—',
                'partner' => $this->customerLabel($document->originDocument ?? $document),
                'branch' => $document->branch?->name ?? '—',
                'status' => (string) $document->status,
            ];
            $text = "Envio {$row['number']}: cliente {$row['partner']}, filial {$row['branch']}, situação {$row['status']}.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = Shipment::query()->whereNotIn('status', ['cancelled', 'completed']);
        $count = (clone $query)->count();
        $samples = (clone $query)
            ->with(['originDocument.parties.partner', 'branch'])
            ->orderByDesc('updated_at')
            ->limit(self::SAMPLE_LIMIT)
            ->get();

        $rows = $samples->map(fn (Shipment $shipment) => [
            'number' => $shipment->number ?? '—',
            'partner' => $this->customerLabel($shipment->originDocument ?? $shipment),
            'branch' => $shipment->branch?->name ?? '—',
            'status' => (string) $shipment->status,
        ])->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhum envio pendente de conclusão.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['partner']})");
        $text = $count === 1
            ? "1 envio em aberto.{$examples}"
            : "{$count} envios em aberto.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function reservaSemMovimento(?CommercialDocument $document): CatalogAgentFactResult
    {
        $cutoff = now()->subDays(3);
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Reservation) {
            $document->loadMissing('originDocument');
            $days = (int) Carbon::parse($document->updated_at)->diffInDays(now());
            $row = [
                'number' => $document->number ?? '—',
                'rental' => $document->originDocument?->number ?? '—',
                'days_idle' => $days,
            ];
            $text = "Reserva {$row['number']}: locação {$row['rental']}, {$days} dia(s) sem movimentação.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = OperationalCommitment::query()
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->where('updated_at', '<=', $cutoff);
        $count = (clone $query)->count();
        $samples = (clone $query)->with('originDocument')->orderByDesc('updated_at')->limit(self::SAMPLE_LIMIT)->get();
        $rows = $samples->map(fn (OperationalCommitment $reservation) => [
            'number' => $reservation->number ?? '—',
            'rental' => $reservation->originDocument?->number ?? '—',
            'days_idle' => (int) Carbon::parse($reservation->updated_at)->diffInDays(now()),
        ])->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma reserva parada há mais de 3 dias.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} (loc. {$row['rental']})");
        $text = $count === 1
            ? "1 reserva sem movimentação há mais de 3 dias.{$examples}"
            : "{$count} reservas sem movimentação há mais de 3 dias.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function vistoriaAberta(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Inspection) {
            $document->loadMissing(['originDocument', 'predecessor']);
            $days = (int) Carbon::parse($document->created_at)->diffInDays(now());
            $linked = $document->predecessor?->number ?? $document->originDocument?->number ?? '—';
            $row = ['number' => $document->number ?? '—', 'linked' => $linked, 'days_open' => $days];
            $text = "Vistoria {$row['number']}: vínculo {$row['linked']}, {$days} dia(s) em aberto.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = Inspection::query()->whereNotIn('status', ['completed', 'cancelled']);
        $count = (clone $query)->count();
        $samples = (clone $query)->with(['originDocument', 'predecessor'])->orderByDesc('created_at')->limit(self::SAMPLE_LIMIT)->get();
        $rows = $samples->map(function (Inspection $inspection) {
            $days = (int) Carbon::parse($inspection->created_at)->diffInDays(now());

            return [
                'number' => $inspection->number ?? '—',
                'linked' => $inspection->predecessor?->number ?? $inspection->originDocument?->number ?? '—',
                'days_open' => $days,
            ];
        })->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma vistoria em aberto.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['linked']})");
        $text = $count === 1
            ? "1 vistoria em aberto.{$examples}"
            : "{$count} vistorias em aberto.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function pagarVencendo(?FinancialTitle $financialTitle): CatalogAgentFactResult
    {
        $today = Carbon::today();
        $until = $today->copy()->addDays(7);

        if ($financialTitle !== null && (string) $financialTitle->type === 'payable') {
            $row = [
                'description' => $financialTitle->description ?? '—',
                'partner' => $financialTitle->partner?->name ?? '—',
                'amount' => (float) $financialTitle->amount,
                'due_date' => $financialTitle->due_date?->format('d/m/Y') ?? '—',
            ];
            $text = "Conta a pagar: {$row['partner']}, {$row['description']}, R$ ".number_format($row['amount'], 2, ',', '.').", venc. {$row['due_date']}.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = FinancialTitle::query()
            ->where('type', 'payable')
            ->whereIn('status', self::OPEN_FINANCIAL)
            ->whereBetween('due_date', [$today, $until])
            ->with('partner:id,name')
            ->orderBy('due_date');
        $count = (clone $query)->count();
        $total = (float) (clone $query)->sum('amount');
        $rows = $query->limit(self::SAMPLE_LIMIT)->get()->map(fn (FinancialTitle $title) => [
            'description' => $title->description ?? '—',
            'partner' => $title->partner?->name ?? '—',
            'amount' => (float) $title->amount,
            'due_date' => $title->due_date?->format('d/m/Y') ?? '—',
        ])->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma conta a pagar vence nos próximos 7 dias.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['partner']} ({$row['due_date']})");
        $text = $count === 1
            ? '1 conta a pagar vence nesta semana (R$ '.number_format($total, 2, ',', '.').").{$examples}"
            : "{$count} contas a pagar vencem nesta semana (R$ ".number_format($total, 2, ',', '.').").{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function receberSemBaixa(?FinancialTitle $financialTitle): CatalogAgentFactResult
    {
        $today = Carbon::today();

        if ($financialTitle !== null && (string) $financialTitle->type === 'receivable') {
            $days = $financialTitle->due_date ? max(0, (int) Carbon::parse($financialTitle->due_date)->diffInDays($today, false)) : 0;
            $row = [
                'description' => $financialTitle->description ?? '—',
                'partner' => $financialTitle->partner?->name ?? '—',
                'amount' => (float) $financialTitle->amount,
                'due_date' => $financialTitle->due_date?->format('d/m/Y') ?? '—',
                'days_overdue' => $days,
            ];
            $text = "Recebível {$row['description']}: {$row['partner']}, R$ ".number_format($row['amount'], 2, ',', '.').", venc. {$row['due_date']}, {$days} dia(s) em atraso.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = FinancialTitle::query()
            ->where('type', 'receivable')
            ->whereIn('status', self::OPEN_FINANCIAL)
            ->whereDate('due_date', '<', $today)
            ->with('partner:id,name')
            ->orderBy('due_date');
        $count = (clone $query)->count();
        $rows = $query->limit(self::SAMPLE_LIMIT)->get()->map(fn (FinancialTitle $title) => [
            'description' => $title->description ?? '—',
            'partner' => $title->partner?->name ?? '—',
            'amount' => (float) $title->amount,
            'due_date' => $title->due_date?->format('d/m/Y') ?? '—',
            'days_overdue' => $title->due_date ? max(0, (int) Carbon::parse($title->due_date)->diffInDays($today, false)) : 0,
        ])->all();

        if ($count === 0) {
            $open = FinancialTitle::query()
                ->where('type', 'receivable')
                ->whereIn('status', self::OPEN_FINANCIAL)
                ->count();

            $text = $open > 0
                ? "{$open} título(s) a receber em aberto — nenhum vencido."
                : 'Nenhum recebível em aberto.';

            return $this->result(0, [], $text, []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['partner']} ({$row['description']})");
        $text = $count === 1
            ? "1 recebível vencido em aberto.{$examples}"
            : "{$count} recebíveis vencidos em aberto.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function notaRascunhoAntiga(?FiscalDocument $fiscalDocument): CatalogAgentFactResult
    {
        $cutoff = now()->subHours(48);

        if ($fiscalDocument !== null) {
            $days = (int) Carbon::parse($fiscalDocument->updated_at)->diffInDays(now());
            $origin = $fiscalDocument->commercialDocument?->number ?? '—';
            $row = [
                'number' => $fiscalDocument->number ?? $fiscalDocument->id,
                'origin' => $origin,
                'days_stale' => $days,
            ];
            $text = "NF {$row['number']}: origem {$row['origin']}, {$days} dia(s) em rascunho.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = FiscalDocument::query()
            ->where('status', 'draft')
            ->where('updated_at', '<=', $cutoff);
        $count = (clone $query)->count();
        $samples = (clone $query)->with('commercialDocument:id,number')->orderByDesc('updated_at')->limit(self::SAMPLE_LIMIT)->get();
        $rows = $samples->map(fn (FiscalDocument $doc) => [
            'number' => $doc->number ?? $doc->id,
            'origin' => $doc->commercialDocument?->number ?? '—',
            'days_stale' => (int) Carbon::parse($doc->updated_at)->diffInDays(now()),
        ])->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma nota em rascunho há mais de 48 horas.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => (string) $row['number']);
        $text = $count === 1
            ? "1 nota fiscal em rascunho há mais de 48 horas.{$examples}"
            : "{$count} notas fiscais em rascunho há mais de 48 horas.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function locacaoSemNf(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Rental) {
            $document->loadMissing(['parties.partner', 'financialTitles']);
            $billingDate = $document->financialTitles->first()?->due_date?->format('d/m/Y') ?? '—';
            $row = [
                'number' => $document->number ?? '—',
                'partner' => $this->customerLabel($document),
                'total' => (float) $document->total,
                'billing_date' => $billingDate,
            ];
            $text = "Locação {$row['number']}: cliente {$row['partner']}, R$ ".number_format($row['total'], 2, ',', '.').", faturamento {$row['billing_date']}, sem NF de locação.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereHas('financialTitles', fn (Builder $q) => $q->where('type', 'receivable'))
            ->whereDoesntHave(
                'fiscalDocuments',
                fn (Builder $q) => $q->where('type', FiscalDocumentType::RentalInvoice->value),
            );
        $count = (clone $query)->count();
        $rows = $this->mapCommercialSamples($query, function (CommercialDocument $doc) {
            $doc->loadMissing('financialTitles');

            return [
                'number' => $doc->number ?? '—',
                'partner' => $this->customerLabel($doc),
                'total' => (float) $doc->total,
                'billing_date' => $doc->financialTitles->first()?->due_date?->format('d/m/Y') ?? '—',
            ];
        });

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma locação com cobrança sem fatura de locação fiscal vinculada.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['partner']})");
        $text = $count === 1
            ? "1 locação faturada sem documento fiscal de locação.{$examples}"
            : "{$count} locações faturadas sem documento fiscal de locação.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function osCampoPendente(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::ServiceOrder) {
            $days = $document->due_at ? max(0, (int) Carbon::parse($document->due_at)->diffInDays(now(), false)) : null;
            $row = [
                'number' => $document->number ?? '—',
                'partner' => $this->customerLabel($document),
                'scheduled' => $document->scheduled_date?->format('d/m/Y') ?? 'sem data',
                'days_overdue' => $days,
            ];
            $text = "O.S. {$row['number']}: cliente {$row['partner']}, agendamento {$row['scheduled']}.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereIn('status', self::OPEN_SERVICE_ORDERS);
        $count = (clone $query)->count();
        $noSchedule = (clone $query)->whereNull('scheduled_date')->count();
        $rows = $this->mapCommercialSamples($query, fn (CommercialDocument $doc) => [
            'number' => $doc->number ?? '—',
            'partner' => $this->customerLabel($doc),
            'scheduled' => $doc->scheduled_date?->format('d/m/Y') ?? 'sem data',
        ]);

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma ordem de serviço de campo em aberto.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['partner']})");
        $base = $count === 1 ? '1 ordem de serviço em aberto' : "{$count} ordens de serviço em aberto";
        $text = $noSchedule > 0
            ? "{$base}; {$noSchedule} sem data agendada.{$examples}"
            : "{$base}.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function estoqueMinimo(): CatalogAgentFactResult
    {
        $allCritical = $this->criticalStockRows(limit: null);
        $count = count($allCritical);
        $samples = array_slice($allCritical, 0, self::SAMPLE_LIMIT);

        if ($count === 0) {
            return $this->result(0, [], 'Nenhum produto abaixo do estoque mínimo configurado.', []);
        }

        $examples = $this->formatExamples($samples, fn (array $row) => "{$row['sku']} ({$row['warehouse']})");
        $text = $count === 1
            ? "1 produto abaixo do estoque mínimo.{$examples}"
            : "{$count} produtos abaixo do estoque mínimo.{$examples}";

        return $this->result($count, $samples, $text, $this->identifiersFromRows($samples));
    }

    private function transferenciaPendente(): CatalogAgentFactResult
    {
        $cutoff = now()->subDay();
        $query = StockMovement::query()
            ->where('type', StockMovementType::TransferOut)
            ->where('created_at', '<=', $cutoff)
            ->with(['warehouse:id,name', 'destinationWarehouse:id,name']);
        $count = (clone $query)->count();
        $rows = $query->orderByDesc('created_at')->limit(self::SAMPLE_LIMIT)->get()->map(fn (StockMovement $movement) => [
            'origin' => $movement->warehouse?->name ?? '—',
            'destination' => $movement->destinationWarehouse?->name ?? '—',
            'days_pending' => (int) Carbon::parse($movement->created_at)->diffInDays(now()),
        ])->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma transferência de saída aguardando conferência há mais de 24 horas.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['origin']} → {$row['destination']}");
        $text = $count === 1
            ? '1 transferência de saída há mais de 24 horas — conferir recebimento no destino.'
            : "{$count} transferências de saída há mais de 24 horas — conferir recebimento no destino.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function parceiroIncompleto(): CatalogAgentFactResult
    {
        $query = Partner::query()
            ->where(function (Builder $q) {
                $q->where('is_client', true)
                    ->orWhere('is_supplier', true)
                    ->orWhere('is_carrier', true);
            })
            ->where(function (Builder $q) {
                $q->where(function (Builder $inner) {
                    $inner->whereNull('document')->orWhere('document', '');
                })->orWhere(function (Builder $inner) {
                    $inner->where(function (Builder $role) {
                        $role->where('is_client', true)->orWhere('is_supplier', true);
                    })->where(function (Builder $email) {
                        $email->whereNull('email')->orWhere('email', '');
                    });
                });
            });
        $count = (clone $query)->count();
        $samples = (clone $query)->orderBy('name')->limit(self::SAMPLE_LIMIT)->get();
        $rows = $samples->map(fn (Partner $partner) => [
            'name' => $partner->name,
            'missing' => $this->missingPartnerFields($partner),
        ])->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhum parceiro ativo com cadastro incompleto (documento ou e-mail).', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['name']} ({$row['missing']})");
        $text = $count === 1
            ? "1 parceiro com cadastro incompleto.{$examples}"
            : "{$count} parceiros com cadastro incompleto.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function produtoSemDadoFiscal(): CatalogAgentFactResult
    {
        $query = Product::query()
            ->where('is_service', false)
            ->where(function (Builder $q) {
                $q->where('sale_enabled', true)->orWhere('rental_enabled', true);
            })
            ->whereNull('ncm_id');
        $count = (clone $query)->count();
        $rows = $query->orderBy('sku')->limit(self::SAMPLE_LIMIT)->get()->map(fn (Product $product) => [
            'sku' => $product->sku ?? '—',
            'name' => $product->name,
            'missing' => 'NCM',
        ])->all();

        if ($count === 0) {
            return $this->result(0, [], 'Nenhum produto comercial sem NCM configurado.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => (string) $row['sku']);
        $text = $count === 1
            ? "1 produto sem NCM.{$examples}"
            : "{$count} produtos sem NCM.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function resumoManha(): CatalogAgentFactResult
    {
        $cobrador = $this->cobrador(null);
        $locacao = $this->locacaoFim(null);
        $chamados = $this->chamadosSemResponsavel(null);
        $date = now()->format('d/m/Y');
        $text = "Resumo da manhã — {$date}\n"
            ."Financeiro: {$cobrador->summaryText}\n"
            ."Locações: {$locacao->summaryText}\n"
            ."Chamados: {$chamados->summaryText}";
        $rows = [
            ['block' => 'financeiro', 'text' => $cobrador->summaryText],
            ['block' => 'locacoes', 'text' => $locacao->summaryText],
            ['block' => 'chamados', 'text' => $chamados->summaryText],
        ];
        $identifiers = array_values(array_unique(array_merge(
            $cobrador->requiredIdentifiers,
            $locacao->requiredIdentifiers,
            $chamados->requiredIdentifiers,
        )));
        $count = $cobrador->count + $locacao->count + $chamados->count;

        return $this->result($count, $rows, $text, $identifiers);
    }

    private function cobrador(?FinancialTitle $financialTitle): CatalogAgentFactResult
    {
        $today = Carbon::today();
        if ($financialTitle !== null) {
            $financialTitle->loadMissing('partner:id,name');
            $due = $financialTitle->due_date !== null ? Carbon::parse($financialTitle->due_date) : null;
            $label = $due && $due->lt($today) ? 'vencido' : 'a vencer em breve';
            $days = $due && $due->lt($today) ? (int) $due->diffInDays($today) : 0;
            $row = [
                'description' => $financialTitle->description ?? '—',
                'partner' => $financialTitle->partner?->name ?? '—',
                'amount' => (float) $financialTitle->amount,
                'due_date' => $due?->format('d/m/Y') ?? '—',
                'status_label' => $label,
                'days_overdue' => $days,
            ];
            $text = "Cobrança — {$row['description']}: {$row['partner']}, {$label}, R$ ".number_format($row['amount'], 2, ',', '.')
                .($days > 0 ? ", {$days} dia(s) em atraso." : '.');

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $overdueQuery = FinancialTitle::query()
            ->where('type', 'receivable')
            ->whereIn('status', self::OPEN_FINANCIAL)
            ->whereDate('due_date', '<', $today);
        $overdue = (clone $overdueQuery)->count();
        $dueSoon = FinancialTitle::query()
            ->where('type', 'receivable')
            ->whereIn('status', self::OPEN_FINANCIAL)
            ->whereBetween('due_date', [$today, $today->copy()->addDays(3)])
            ->count();
        $rows = (clone $overdueQuery)->with('partner:id,name')->orderBy('due_date')->limit(self::SAMPLE_LIMIT)->get()->map(fn (FinancialTitle $title) => [
            'description' => $title->description ?? '—',
            'partner' => $title->partner?->name ?? '—',
            'amount' => (float) $title->amount,
        ])->all();

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['partner']} ({$row['description']})");
        $text = "Cobrança: {$overdue} vencido(s), {$dueSoon} a vencer em 3 dias.{$examples}";
        $count = $overdue + $dueSoon;

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function locacaoFim(?CommercialDocument $document): CatalogAgentFactResult
    {
        $daysWindow = 3;
        $today = Carbon::today();
        $until = $today->copy()->addDays($daysWindow);

        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Rental) {
            $document->loadMissing(['parties.partner', 'branch']);
            $row = [
                'number' => $document->number ?? '—',
                'partner' => $this->customerLabel($document),
                'end_date' => $document->end_date?->format('d/m/Y') ?? '—',
                'branch' => $document->branch?->name ?? '—',
            ];
            $text = "Locação {$row['number']}: cliente {$row['partner']}, término {$row['end_date']}, filial {$row['branch']}.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereNotNull('end_date')
            ->whereDate('end_date', '>=', $today)
            ->whereDate('end_date', '<=', $until);
        $count = (clone $query)->count();
        $rows = $this->mapCommercialSamples($query, fn (CommercialDocument $doc) => [
            'number' => $doc->number ?? '—',
            'partner' => $this->customerLabel($doc),
            'end_date' => $doc->end_date?->format('d/m/Y') ?? '—',
        ]);

        if ($count === 0) {
            return $this->result(0, [], 'Nenhuma locação terminando em breve.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['partner']})");
        $text = $count === 1
            ? "1 locação termina nos próximos {$daysWindow} dias.{$examples}"
            : "{$count} locações terminam nos próximos {$daysWindow} dias.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function chamadosSemResponsavel(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document !== null && $this->documentType($document) === CommercialDocumentType::Ticket) {
            $document->loadMissing(['ticketDetails', 'parties.partner']);
            $days = (int) Carbon::parse($document->created_at)->diffInDays(now());
            $row = [
                'number' => $document->number ?? '—',
                'partner' => $this->customerLabel($document),
                'priority' => $document->ticketDetails?->priority?->label() ?? '—',
                'days_open' => $days,
            ];
            $text = "Chamado {$row['number']}: cliente {$row['partner']}, prioridade {$row['priority']}, {$days} dia(s) em fila sem responsável.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->whereHas('ticketDetails', fn (Builder $q) => $q->whereNull('assigned_to'));
        $count = (clone $query)->count();
        $rows = $this->mapCommercialSamples($query, fn (CommercialDocument $ticket) => [
            'number' => $ticket->number ?? '—',
            'partner' => $this->customerLabel($ticket),
            'priority' => $ticket->ticketDetails?->priority?->label() ?? '—',
            'days_open' => (int) Carbon::parse($ticket->created_at)->diffInDays(now()),
        ]);

        if ($count === 0) {
            return $this->result(0, [], 'Nenhum chamado pendente de atribuição.', []);
        }

        $examples = $this->formatExamples($rows, fn (array $row) => "{$row['number']} ({$row['partner']})");
        $text = $count === 1
            ? "1 chamado sem responsável.{$examples}"
            : "{$count} chamados sem responsável.{$examples}";

        return $this->result($count, $rows, $text, $this->identifiersFromRows($rows));
    }

    private function notaRejeitada(?FiscalDocument $fiscalDocument, ?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($fiscalDocument !== null) {
            $number = $fiscalDocument->number ?? $fiscalDocument->id;
            $type = $fiscalDocument->type instanceof FiscalDocumentType
                ? $fiscalDocument->type->label()
                : (string) $fiscalDocument->type;
            $motivo = trim((string) $fiscalDocument->status_message);
            $row = ['number' => $number, 'type' => $type, 'message' => $motivo !== '' ? $motivo : '—'];
            $text = $motivo !== ''
                ? "NF {$number} ({$type}) rejeitada: {$motivo}"
                : "NF {$number} ({$type}) rejeitada: motivo não gravado no sistema — abrir o módulo fiscal.";

            return $this->result(1, [$row], $text, $this->identifiersFromRows([$row]));
        }

        $text = $document !== null
            ? 'Nota rejeitada: verifique o motivo no módulo fiscal (sem retransmissão automática).'
            : 'Nota rejeitada: aguardando evento fiscal.';

        return $this->result(0, [], $text, []);
    }

    private function conferenteVendas(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document === null) {
            return $this->result(0, [], 'Conferente: nenhum documento no gatilho.', []);
        }

        $type = $this->documentType($document);
        $missing = match ($type) {
            CommercialDocumentType::Sale => ! $document->parties()->where('role', 'carrier')->exists()
                ? 'transportadora'
                : null,
            CommercialDocumentType::Rental => ! filled($document->warehouse_id)
                ? 'depósito'
                : null,
            default => 'tipo de documento não elegível',
        };

        $row = [
            'number' => $document->number ?? '—',
            'type' => $type?->value ?? (string) $document->type,
            'missing' => $missing ?? 'nenhum campo obrigatório em falta no filtro atual',
        ];
        $text = $missing !== null
            ? "Documento {$row['number']} ({$row['type']}): falta {$missing}."
            : "Documento {$row['number']}: conferência ok para o filtro missing_data.";

        return $this->result($missing !== null ? 1 : 0, [$row], $text, $this->identifiersFromRows([$row]));
    }

    private function expedidor(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document === null) {
            return $this->result(0, [], 'Expedidor: sem locação no gatilho.', []);
        }

        if ($this->documentType($document) !== CommercialDocumentType::Rental) {
            return $this->result(0, [], 'Expedidor: documento não é locação.', []);
        }

        $hasReservation = $document->children()
            ->where('type', CommercialDocumentType::Reservation->value)
            ->exists();
        $row = [
            'number' => $document->number ?? '—',
            'has_reservation' => $hasReservation ? 'sim' : 'não',
        ];
        $text = $hasReservation
            ? "Locação {$row['number']}: reserva operacional já existente."
            : "Locação {$row['number']}: falta reserva operacional.";

        return $this->result($hasReservation ? 0 : 1, [$row], $text, $this->identifiersFromRows([$row]));
    }

    private function retornoVistoria(?CommercialDocument $document): CatalogAgentFactResult
    {
        if ($document === null) {
            return $this->result(0, [], 'Retorno registrado: conferir vistoria pendente.', []);
        }

        $hasInspection = Inspection::query()
            ->where('predecessor_id', $document->id)
            ->whereNotIn('status', ['cancelled'])
            ->exists();
        $row = [
            'number' => $document->number ?? '—',
            'inspection' => $hasInspection ? 'vinculada' : 'ausente',
        ];
        $text = $hasInspection
            ? "Retorno {$row['number']}: vistoria já vinculada."
            : "Retorno {$row['number']}: abrir ou agendar vistoria operacional.";

        return $this->result($hasInspection ? 0 : 1, [$row], $text, $this->identifiersFromRows([$row]));
    }

    private function idleTicketsQuery(Carbon $cutoff): Builder
    {
        $sla = TicketOccurrenceType::SlaEvent->value;

        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->whereIn('status', self::OPEN_TICKETS)
            ->whereRaw(
                'COALESCE((SELECT MAX(occurred_at) FROM ticket_occurrences WHERE commercial_document_id = commercial_documents.id AND type != ?), commercial_documents.created_at) <= ?',
                [$sla, $cutoff],
            );
    }

    private function lastTicketInteractionAt(CommercialDocument $ticket): Carbon
    {
        $last = TicketOccurrence::query()
            ->where('commercial_document_id', $ticket->id)
            ->where('type', '!=', TicketOccurrenceType::SlaEvent->value)
            ->max('occurred_at');

        return $last !== null ? Carbon::parse($last) : Carbon::parse($ticket->created_at);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function criticalStockRows(?int $limit = self::SAMPLE_LIMIT): array
    {
        $products = Product::query()
            ->where('is_service', false)
            ->whereNotNull('stock_min')
            ->get(['id', 'sku', 'name', 'stock_min', 'control_mode', 'is_service', 'rental_enabled', 'sale_enabled', 'tracks_stock']);

        if ($products->isEmpty()) {
            return [];
        }

        $ids = $products->pluck('id');
        $availableAssets = Asset::query()
            ->whereIn('product_id', $ids)
            ->where('status', AssetStatus::Available->value)
            ->selectRaw('product_id, COUNT(*) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');
        $balances = StockBalance::query()
            ->whereIn('product_id', $ids)
            ->selectRaw('product_id, warehouse_id, SUM(quantity - reserved_quantity) as available')
            ->groupBy('product_id', 'warehouse_id')
            ->get();
        $warehouseNames = Warehouse::query()
            ->whereIn('id', $balances->pluck('warehouse_id')->filter()->unique())
            ->pluck('name', 'id');

        $rows = [];
        foreach ($products as $product) {
            $minimum = (float) $product->stock_min;

            if (ProductStockRules::hasRentalFleet($product)) {
                $available = (int) ($availableAssets[$product->id] ?? 0);
                if ($available < $minimum) {
                    $rows[] = [
                        'sku' => $product->sku ?? '—',
                        'name' => $product->name,
                        'warehouse' => 'frota',
                        'balance' => $available,
                        'minimum' => $minimum,
                    ];
                }

                continue;
            }

            if (ProductStockRules::hasSaleQuantityStock($product)) {
                foreach ($balances->where('product_id', $product->id) as $balance) {
                    $available = (float) $balance->available;
                    if ($available < $minimum) {
                        $rows[] = [
                            'sku' => $product->sku ?? '—',
                            'name' => $product->name,
                            'warehouse' => $warehouseNames[$balance->warehouse_id] ?? '—',
                            'balance' => $available,
                            'minimum' => $minimum,
                        ];
                    }
                }
            }
        }

        if ($limit === null) {
            return $rows;
        }

        return array_slice($rows, 0, $limit);
    }

    private function missingPartnerFields(Partner $partner): string
    {
        $missing = [];
        if (! filled($partner->document)) {
            $missing[] = 'documento';
        }
        if (($partner->is_client || $partner->is_supplier) && ! filled($partner->email)) {
            $missing[] = 'e-mail';
        }

        return $missing === [] ? '—' : implode(', ', $missing);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function identifiersFromRows(array $rows): array
    {
        $identifiers = [];
        foreach ($rows as $row) {
            foreach (['number', 'name', 'sku', 'description', 'partner'] as $key) {
                if (! empty($row[$key]) && $row[$key] !== '—') {
                    $identifiers[] = (string) $row[$key];
                }
            }
        }

        return array_values(array_unique($identifiers));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): string  $format
     */
    private function formatExamples(array $rows, callable $format): string
    {
        if ($rows === []) {
            return '';
        }

        $parts = array_map($format, $rows);

        return ' Ex.: '.implode(', ', $parts).'.';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function result(int $count, array $rows, string $summaryText, array $identifiers): CatalogAgentFactResult
    {
        return new CatalogAgentFactResult($count, $rows, $summaryText, $identifiers);
    }

    /**
     * @param  callable(CommercialDocument): array<string, mixed>  $mapper
     * @return list<array<string, mixed>>
     */
    private function mapCommercialSamples(Builder $query, callable $mapper): array
    {
        return (clone $query)
            ->with(['parties.partner', 'ticketDetails'])
            ->orderByDesc('updated_at')
            ->limit(self::SAMPLE_LIMIT)
            ->get()
            ->map(fn (CommercialDocument $doc) => $mapper($doc))
            ->all();
    }

    private function customerLabel(?CommercialDocument $document): string
    {
        if ($document === null) {
            return '—';
        }

        $document->loadMissing(['parties.partner', 'ticketDetails']);
        $name = $document->parties->first()?->partner?->name;
        if (filled($name)) {
            return $name;
        }

        return $document->ticketDetails?->requester_name ?? '—';
    }

    private function assigneeLabel(?string $userId): string
    {
        if (! filled($userId)) {
            return 'sem responsável';
        }

        return User::query()->find($userId)?->name ?? 'sem responsável';
    }

    private function documentType(CommercialDocument $document): ?CommercialDocumentType
    {
        return $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);
    }
}
