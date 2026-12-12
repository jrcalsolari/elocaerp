<?php

namespace App\Http\Requests\Partner\Concerns;

use App\Support\Brazilian\BrazilianInputNormalizer;

trait NormalizesPartnerInput
{
    protected function normalizePartnerInput(): void
    {
        $normalized = BrazilianInputNormalizer::formatPartnerPayloadForStorage($this->all());

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }
}
