<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Enums\RentalBillingMode;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Services\Organization\DocumentSequenceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class FiscalBillingService
{
    public function __construct(
        private readonly TaxEngineService $taxEngine,
        private readonly FiscalParametrizationGate $gate,
        private readonly FiscalDocumentBuilderService $builder,
        private readonly DocumentSequenceService $documentSequences,
    ) {}

    /**
     * @return array{primary: FiscalDocument, documents: Collection<int, FiscalDocument>}
     */
    public function billFromCycle(BillingCycle $cycle, ?Partner $partner = null): array
    {
        $document = $cycle->commercialDocument;
        $document?->loadMissing(['items.product.serviceActivity', 'items.product.ncm', 'items.product.category', 'branch']);
        $partner ??= $this->resolvePartner($document);
        $branch = $document?->branch;

        $this->gate->assertReady($branch, $partner, $document, (int) ($cycle->period_end?->format('Y') ?? now()->year));

        $taxResult = $this->taxEngine->calculate($this->engineInput(
            (float) $cycle->amount,
            $document,
            $partner,
            $branch,
            $cycle->period_end?->toDateString() ?? now()->toDateString(),
        ));

        $mode = $branch?->rental_billing_mode ?? RentalBillingMode::InvoiceAndNfse;
        $documents = collect();

        if ($mode->generatesRentalInvoice()) {
            $rentalInvoice = $this->createRentalInvoice($cycle, $document, $partner, $branch, $taxResult);
            $documents->push($rentalInvoice);

            if ($mode->generatesNfse()) {
                $documents->push($this->builder->buildNfseFromBillingDocument($rentalInvoice, $taxResult));
            }
        } elseif ($mode->generatesNfse()) {
            $nfse = $this->builder->buildNfseFromCycle($cycle, $partner, $branch, $taxResult);
            $documents->push($nfse);
        }

        $primary = $documents->first(fn (FiscalDocument $doc) => $doc->isRentalInvoice())
            ?? $documents->first();

        return [
            'primary' => $primary ?? throw new \RuntimeException('Nenhum documento fiscal gerado.'),
            'documents' => $documents,
        ];
    }

    /**
     * @param  FiscalDocument|null  $reuse  rascunho da mesma origem a refazer com o conteúdo atual do documento
     *                                      (cliente, itens, totais), mantendo id, número e série (QA2-COM-057)
     */
    public function createFromDocument(
        CommercialDocument $document,
        ?FiscalDocumentType $forcedType = null,
        ?FiscalDocument $reuse = null,
    ): FiscalDocument {
        $document->loadMissing(['items.product.serviceActivity', 'items.product.ncm', 'items.product.category']);
        $partner = $this->resolvePartner($document);

        $this->gate->assertReady(
            $document->branch,
            $partner,
            $document,
            (int) ($document->issue_date?->format('Y') ?? now()->year),
            $forcedType,
        );

        $taxResult = $this->taxEngine->calculate($this->engineInput(
            (float) $document->subtotal,
            $document,
            $partner,
            $document->branch,
            $document->issue_date?->toDateString() ?? now()->toDateString(),
        ));

        $type = $forcedType ?? match ($taxResult['dfe_type'] ?? 'nfse') {
            'nfe' => FiscalDocumentType::Nfe,
            'nfce' => FiscalDocumentType::Nfce,
            default => FiscalDocumentType::Nfse,
        };

        $attributes = [
            'type' => $type,
            'status' => 'draft',
            'commercial_document_id' => $document->id,
            'partner_id' => $partner?->id,
            'branch_id' => $document->branch_id,
            'competence_date' => $document->issue_date ?? now(),
            'due_date' => $document->end_date,
            'gross_amount' => $taxResult['gross_amount'],
            'tax_total' => $taxResult['tax_amount'],
            'withholding_amount' => $taxResult['withholding_amount'],
            'net_amount' => $taxResult['net_amount'],
            'subtotal' => $taxResult['gross_amount'],
            'total' => $taxResult['gross_amount'],
            'tax_snapshot' => $taxResult,
            'withholdings' => $taxResult['withholdings'],
        ];

        if ($reuse !== null) {
            $reuse->update($attributes);
            $billingDoc = $reuse->fresh();
        } else {
            $billingDoc = FiscalDocument::query()->create(['uuid' => (string) Str::uuid(), ...$attributes]);
        }

        return $this->builder->enrichFiscalPayload($billingDoc, $taxResult, $type->value);
    }

    public function refreshTaxes(FiscalDocument $document): FiscalDocument
    {
        $document->loadMissing(['commercialDocument.items.product.serviceActivity', 'commercialDocument.items.product.ncm', 'commercialDocument.items.product.category', 'partner.addresses', 'branch']);
        $commercial = $document->commercialDocument;
        if (! $commercial) {
            return $document;
        }

        $partner = $document->partner ?? $this->resolvePartner($commercial);
        $taxResult = $this->taxEngine->calculate($this->engineInput(
            (float) ($commercial->subtotal ?? $document->gross_amount ?? $document->total),
            $commercial,
            $partner,
            $document->branch ?? $commercial->branch,
            $document->competence_date?->toDateString()
                ?? $commercial->issue_date?->toDateString()
                ?? now()->toDateString(),
        ));

        return $this->builder->enrichFiscalPayload(
            $document,
            $taxResult,
            $document->type instanceof FiscalDocumentType ? $document->type->value : (string) $document->type,
        );
    }

    public function billFromPurchaseOrder(CommercialDocument $document): FiscalDocument
    {
        $document->loadMissing(['items.product', 'parties.partner', 'branch']);
        $partner = $document->parties()->where('role', 'supplier')->first()?->partner;

        $this->gate->assertReady(
            $document->branch,
            $partner,
            $document,
            (int) ($document->issue_date?->format('Y') ?? now()->year),
        );

        $taxResult = $this->taxEngine->calculate($this->engineInput(
            (float) $document->subtotal,
            $document,
            $partner,
            $document->branch,
            $document->issue_date?->toDateString() ?? now()->toDateString(),
        ));

        $billingDoc = FiscalDocument::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => FiscalDocumentType::NfPurchase,
            'status' => 'imported',
            'number' => 'NFC-'.$document->number,
            'commercial_document_id' => $document->id,
            'partner_id' => $partner?->id,
            'branch_id' => $document->branch_id,
            'competence_date' => $document->issue_date ?? now(),
            'gross_amount' => $taxResult['gross_amount'],
            'tax_total' => $taxResult['tax_amount'],
            'withholding_amount' => $taxResult['withholding_amount'],
            'net_amount' => $taxResult['net_amount'],
            'subtotal' => $taxResult['gross_amount'],
            'total' => $taxResult['gross_amount'],
            'tax_snapshot' => $taxResult,
            'withholdings' => $taxResult['withholdings'],
        ]);

        return $this->builder->enrichFiscalPayload($billingDoc, $taxResult, FiscalDocumentType::NfPurchase->value);
    }

    /**
     * @param  array<string, mixed>  $taxResult
     */
    private function createRentalInvoice(
        BillingCycle $cycle,
        ?CommercialDocument $document,
        ?Partner $partner,
        mixed $branch,
        array $taxResult,
    ): FiscalDocument {
        return FiscalDocument::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => FiscalDocumentType::RentalInvoice,
            'status' => 'issued',
            'number' => $this->documentSequences->allocate(FiscalDocumentType::RentalInvoice->value, $branch?->id),
            'commercial_document_id' => $cycle->commercial_document_id,
            'billing_cycle_id' => $cycle->id,
            'partner_id' => $partner?->id,
            'branch_id' => $branch?->id,
            'competence_date' => $cycle->period_end ?? now(),
            'due_date' => $cycle->due_date,
            'issue_date' => now(),
            'gross_amount' => $taxResult['gross_amount'],
            'tax_total' => $taxResult['tax_amount'],
            'withholding_amount' => $taxResult['withholding_amount'],
            'net_amount' => $taxResult['net_amount'],
            'subtotal' => $taxResult['gross_amount'],
            'total' => $taxResult['gross_amount'],
            'tax_snapshot' => $taxResult,
            'withholdings' => $taxResult['withholdings'],
            'metadata' => [
                'cycle_number' => $cycle->cycle_number,
                'period_start' => $cycle->period_start?->toDateString(),
                'period_end' => $cycle->period_end?->toDateString(),
            ],
        ]);
    }

    private function resolvePartner(?CommercialDocument $document): ?Partner
    {
        return $document?->parties()->where('role', 'customer')->first()?->partner
            ?? $document?->parties()->where('role', 'client')->first()?->partner;
    }

    /**
     * @return array<string, mixed>
     */
    private function engineInput(float $baseAmount, ?CommercialDocument $document, ?Partner $partner, mixed $branch, string $competenceDate): array
    {
        $primaryAddress = $partner?->addresses()->where('is_primary', true)->first();

        return [
            'base_amount' => $baseAmount,
            'freight_amount' => (float) ($document?->freight_amount ?? 0),
            'unconditional_discount' => (float) ($document?->discount ?? 0),
            'partner' => $partner,
            'branch' => $branch,
            'commercial_document' => $document,
            'competence_date' => $competenceDate,
            'labor_assignment' => (bool) ($document?->labor_assignment ?? false),
            'presencial_dispensa_licitacao' => (bool) ($document?->presencial_dispensa_licitacao ?? false),
            'operation_nature_id' => $document?->operation_nature_id,
            'destination_state' => strtoupper((string) ($primaryAddress?->state ?? $branch?->address['state'] ?? 'SP')),
            'ind_final' => (bool) ($partner?->ind_final ?? false),
            'is_shipment' => (bool) ($document?->metadata['is_shipment'] ?? false),
            'is_return' => (bool) ($document?->metadata['is_return'] ?? false),
            'is_same_company_transfer' => (bool) ($document?->metadata['is_same_company_transfer'] ?? false),
            'presencial_sale' => (bool) ($document?->metadata['presencial_sale'] ?? false),
        ];
    }
}
