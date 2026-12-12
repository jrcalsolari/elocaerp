<?php

namespace App\Services\Field;

use App\Mail\FieldQuotationSharedMail;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class FieldMobileQuotationMailService
{
    public function sendForQuotation(CommercialDocument $quotation, string $email): void
    {
        if ($quotation->type->value !== 'quotation') {
            throw ValidationException::withMessages(['quotation' => ['Documento não é orçamento.']]);
        }

        $quotation->load(['items.product', 'parties.partner']);

        try {
            Mail::to($email)->queue(new FieldQuotationSharedMail($quotation));
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages([
                'email' => ['Não foi possível enfileirar o e-mail: '.$exception->getMessage()],
            ]);
        }
    }

    public function resolveClientEmail(FieldVisit $visit): ?string
    {
        $visit->loadMissing('address.partner');

        return $visit->address?->partner?->email;
    }
}
