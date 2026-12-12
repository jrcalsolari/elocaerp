<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDocument;
use Illuminate\Validation\ValidationException;

/**
 * Gate de transmissão — RN-FAT-04 + certificado A1 + CSC + série.
 */
class FiscalTransmissionGate
{
    public function __construct(
        private readonly FiscalParametrizationGate $parametrizationGate,
        private readonly CertificateA1Service $certificateService,
    ) {}

    public function assertReady(FiscalDocument $document): void
    {
        $errors = $this->missing($document);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @return array<string, string>
     */
    public function missing(FiscalDocument $document): array
    {
        if (! $document->type?->isFiscalTransmission()) {
            return ['type' => 'Documento não é transmissível.'];
        }

        $document->loadMissing(['branch', 'partner', 'commercialDocument', 'items']);

        $branch = $document->branch;
        $partner = $document->partner;
        $commercial = $document->commercialDocument;
        $year = (int) ($document->competence_date?->format('Y') ?? now()->year);

        $errors = $this->parametrizationGate->missing($branch, $partner, $commercial, $year, $document->type);
        $errors = array_merge($errors, $this->certificateService->missing($branch, $document->type));

        if ($document->items()->count() === 0 && ! $commercial) {
            $errors['items'] = 'Documento fiscal sem itens para transmissão.';
        }

        return $errors;
    }
}
