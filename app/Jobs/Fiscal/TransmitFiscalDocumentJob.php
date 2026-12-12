<?php

namespace App\Jobs\Fiscal;

use App\Models\FiscalDocument;
use App\Models\Tenant;
use App\Services\Fiscal\FiscalTransmitter;
use App\Services\Fiscal\SefazRateLimitedException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;

class TransmitFiscalDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 20;

    public int $maxExceptions = 1;

    public function __construct(
        public string $tenantId,
        public string $fiscalDocumentId,
    ) {}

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
            $transmitter->transmitNow($document, true);
        } catch (SefazRateLimitedException $exception) {
            $this->release(max(1, $exception->retryAfterSeconds));
        } catch (ValidationException) {
            return;
        }
    }
}
