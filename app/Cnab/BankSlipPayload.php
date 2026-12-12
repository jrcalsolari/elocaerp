<?php

namespace App\Cnab;

final class BankSlipPayload
{
    public function __construct(
        public readonly string $ourNumber,
        public readonly string $documentNumber,
        public readonly string $digitableLine,
        public readonly string $barcode,
        public readonly array $instructionsSnapshot = [],
    ) {}
}
