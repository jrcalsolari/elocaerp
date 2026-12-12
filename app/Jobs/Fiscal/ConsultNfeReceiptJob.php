<?php

namespace App\Jobs\Fiscal;

use App\Models\FiscalDocument;
use App\Models\Tenant;
use App\Services\Fiscal\FiscalTransmitter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;

class ConsultNfeReceiptJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public string $tenantId,
        public string $fiscalDocumentId,
    ) {}

    public function backoff(): array
    {
        return [30, 60, 120, 300];
    }

    public function handle(FiscalTransmitter $transmitter): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if (! $tenant) {
            return;
        }

        tenancy()->initialize($tenant);

        $document = FiscalDocument::query()->find($this->fiscalDocumentId);
        if (! $document || $document->status === 'authorized') {
            return;
        }

        try {
            $transmitter->consultReceipt($document);
        } catch (ValidationException) {
            return;
        }
    }
}
