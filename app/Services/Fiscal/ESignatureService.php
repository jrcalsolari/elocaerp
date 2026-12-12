<?php

namespace App\Services\Fiscal;

use App\Models\CommercialDocument;
use App\Models\EsignatureBatch;
use Illuminate\Support\Str;

class ESignatureService
{
    public function sendStub(CommercialDocument $document, array $signers): EsignatureBatch
    {
        return EsignatureBatch::query()->create([
            'commercial_document_id' => $document->id,
            'provider' => 'clicksign',
            'status' => 'sent',
            'signers' => $signers,
            'external_id' => 'stub-'.Str::uuid(),
            'sent_at' => now(),
        ]);
    }
}
