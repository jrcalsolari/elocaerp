<?php

namespace App\Cnab\Banks;

use App\Enums\CnabOccurrenceEvent;

final class OccurrenceMap
{
    /**
     * @param  array<string, CnabOccurrenceEvent>  $returnMap
     */
    public function __construct(
        private readonly array $returnMap = [],
    ) {}

    public function mapReturn(string $code): CnabOccurrenceEvent
    {
        return $this->returnMap[$code] ?? CnabOccurrenceEvent::InstructionRejected;
    }

    public static function febraban400(): self
    {
        return new self([
            '02' => CnabOccurrenceEvent::Registered,
            '03' => CnabOccurrenceEvent::Rejected,
            '06' => CnabOccurrenceEvent::Paid,
            '09' => CnabOccurrenceEvent::WrittenOff,
            '17' => CnabOccurrenceEvent::Paid,
            '19' => CnabOccurrenceEvent::ProtestScheduled,
            '23' => CnabOccurrenceEvent::Protested,
            '25' => CnabOccurrenceEvent::Protested,
        ]);
    }
}
