<?php

namespace App\Services\Field;

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\FieldLicenseBillingEntry;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\Tenant;
use App\Services\Fiscal\FiscalDocumentBuilderService;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\FiscalParametrizationGate;
use App\Services\Fiscal\TaxEngineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FieldLicenseBillingFiscalService
{
    public function __construct(
        private readonly TaxEngineService $taxEngine,
        private readonly FiscalParametrizationGate $gate,
        private readonly FiscalDocumentBuilderService $builder,
        private readonly FiscalDocumentService $documentService,
    ) {}

    public function issueNfseForEntry(FieldLicenseBillingEntry $entry): ?string
    {
        return DB::connection('central')->transaction(function () use ($entry) {
            $locked = FieldLicenseBillingEntry::query()->lockForUpdate()->find($entry->id);

            if ($locked === null) {
                return null;
            }

            if ($locked->tenant_fiscal_document_uuid) {
                return $locked->tenant_fiscal_document_uuid;
            }

            if ($locked->tenant_financial_title_uuid === null) {
                throw new \InvalidArgumentException('Gere a conta a receber antes da NFS-e.');
            }

            if ((float) $locked->total_amount <= 0) {
                return null;
            }

            $tenant = Tenant::query()->find($locked->tenant_id);
            if ($tenant === null || ! $tenant->isProvisionReady()) {
                throw new \InvalidArgumentException('Tenant indisponível para NFS-e.');
            }

            $fiscalUuid = null;

            $tenant->run(function () use ($locked, &$fiscalUuid) {
                $title = FinancialTitle::query()
                    ->where('uuid', $locked->tenant_financial_title_uuid)
                    ->firstOrFail();

                if ($title->fiscal_document_id) {
                    $existing = FiscalDocument::query()->find($title->fiscal_document_id);
                    if ($existing !== null) {
                        $fiscalUuid = $existing->uuid;

                        return;
                    }
                }

                $branch = Branch::query()->where('is_main', true)->first()
                    ?? Branch::query()->where('active', true)->first();
                $partner = $title->partner_id ? Partner::query()->find($title->partner_id) : null;
                $competence = $title->competence_date?->toDateString() ?? now()->toDateString();
                $year = (int) date('Y', strtotime($competence));

                $fiscal = $this->createDraftNfse($locked, $title, $branch, $partner, $competence, $year);
                $title->update(['fiscal_document_id' => $fiscal->id]);
                $fiscalUuid = $fiscal->uuid;
            });

            $locked->update(['tenant_fiscal_document_uuid' => $fiscalUuid]);

            return $fiscalUuid;
        });
    }

    public function transmitNfseForEntry(FieldLicenseBillingEntry $entry): ?string
    {
        $entry = $entry->fresh();

        if ($entry->tenant_fiscal_document_uuid === null) {
            $this->issueNfseForEntry($entry);
            $entry = $entry->fresh();
        }

        $tenant = Tenant::query()->find($entry->tenant_id);
        if ($tenant === null || ! $tenant->isProvisionReady()) {
            throw new \InvalidArgumentException('Tenant indisponível para emissão NFS-e.');
        }

        $fiscalUuid = $entry->tenant_fiscal_document_uuid;
        $sync = (bool) config('field.license_billing_nfse_sync', true);

        $tenant->run(function () use ($fiscalUuid, $sync, $entry) {
            $document = FiscalDocument::query()
                ->where('uuid', $fiscalUuid)
                ->where('type', FiscalDocumentType::Nfse)
                ->firstOrFail();

            if ($document->status === 'authorized') {
                return;
            }

            try {
                $this->documentService->emit($document, $sync);
            } catch (\Throwable $exception) {
                Log::warning('field.license_billing.nfse_emit_failed', [
                    'entry_id' => $entry->id,
                    'fiscal_document_uuid' => $fiscalUuid,
                    'message' => $exception->getMessage(),
                ]);

                throw $exception;
            }
        });

        return $fiscalUuid;
    }

    private function createDraftNfse(
        FieldLicenseBillingEntry $entry,
        FinancialTitle $title,
        ?Branch $branch,
        ?Partner $partner,
        string $competenceDate,
        int $year,
    ): FiscalDocument {
        $amount = (float) $title->amount;

        try {
            $this->gate->assertReady($branch, $partner, null, $year);

            $taxResult = $this->taxEngine->calculate([
                'base_amount' => $amount,
                'freight_amount' => 0,
                'unconditional_discount' => 0,
                'partner' => $partner,
                'branch' => $branch,
                'competence_date' => $competenceDate,
                'destination_state' => strtoupper((string) ($branch?->address['state'] ?? 'SP')),
                'operation_type' => 'service',
                'labor_assignment' => false,
            ]);

            $fiscal = FiscalDocument::query()->create([
                'uuid' => (string) Str::uuid(),
                'type' => FiscalDocumentType::Nfse,
                'status' => 'draft',
                'partner_id' => $partner?->id,
                'branch_id' => $branch?->id,
                'competence_date' => $competenceDate,
                'issue_date' => now()->toDateString(),
                'due_date' => $title->due_date,
                'gross_amount' => $taxResult['gross_amount'] ?? $amount,
                'tax_total' => $taxResult['tax_amount'] ?? 0,
                'withholding_amount' => $taxResult['withholding_amount'] ?? 0,
                'net_amount' => $taxResult['net_amount'] ?? $amount,
                'subtotal' => $taxResult['gross_amount'] ?? $amount,
                'total' => $taxResult['gross_amount'] ?? $amount,
                'tax_snapshot' => $taxResult,
                'withholdings' => $taxResult['withholdings'] ?? [],
                'metadata' => [
                    'field_license_billing_entry_id' => $entry->id,
                    'financial_title_uuid' => $title->uuid,
                    'source' => 'field_license_billing',
                ],
            ]);

            return $this->builder->enrichFiscalPayload($fiscal, $taxResult, FiscalDocumentType::Nfse->value);
        } catch (ValidationException|\Throwable) {
            return FiscalDocument::query()->create([
                'uuid' => (string) Str::uuid(),
                'type' => FiscalDocumentType::Nfse,
                'status' => 'draft',
                'partner_id' => $partner?->id,
                'branch_id' => $branch?->id,
                'competence_date' => $competenceDate,
                'issue_date' => now()->toDateString(),
                'due_date' => $title->due_date,
                'gross_amount' => $amount,
                'subtotal' => $amount,
                'total' => $amount,
                'metadata' => [
                    'field_license_billing_entry_id' => $entry->id,
                    'financial_title_uuid' => $title->uuid,
                    'description' => $title->description,
                    'source' => 'field_license_billing',
                    'parametrization_pending' => true,
                ],
            ]);
        }
    }
}
