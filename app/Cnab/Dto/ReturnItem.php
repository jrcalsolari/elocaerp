<?php

namespace App\Cnab\Dto;

use App\Enums\CnabOccurrenceEvent;

final class ReturnItem
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public string $ourNumber,
        public string $occurrenceCode,
        public CnabOccurrenceEvent $event,
        public ?float $paidAmount = null,
        public ?float $interestAmount = null,
        public ?float $fineAmount = null,
        public ?float $discountAmount = null,
        public ?string $creditDate = null,
        public array $reasons = [],
    ) {}
}
