<?php

namespace App\Cnab\Dto;

final class CnabInstructions
{
    public function __construct(
        public ?string $interestType = null,
        public ?float $interestValue = null,
        public ?int $interestAfterDays = null,
        public ?string $fineType = null,
        public ?float $fineValue = null,
        public ?int $fineAfterDays = null,
        public ?int $protestDays = null,
        public ?int $negativationDays = null,
        public ?int $writeOffDays = null,
        public array $messages = [],
    ) {}

    public static function fromArray(?array $data): ?self
    {
        if ($data === null || $data === []) {
            return null;
        }

        return new self(
            interestType: $data['interest_type'] ?? null,
            interestValue: isset($data['interest_value']) ? (float) $data['interest_value'] : null,
            interestAfterDays: isset($data['interest_after_days']) ? (int) $data['interest_after_days'] : null,
            fineType: $data['fine_type'] ?? null,
            fineValue: isset($data['fine_value']) ? (float) $data['fine_value'] : null,
            fineAfterDays: isset($data['fine_after_days']) ? (int) $data['fine_after_days'] : null,
            protestDays: isset($data['protest_days']) ? (int) $data['protest_days'] : null,
            negativationDays: isset($data['negativation_days']) ? (int) $data['negativation_days'] : null,
            writeOffDays: isset($data['write_off_days']) ? (int) $data['write_off_days'] : null,
            messages: $data['messages'] ?? [],
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'interest_type' => $this->interestType,
            'interest_value' => $this->interestValue,
            'interest_after_days' => $this->interestAfterDays,
            'fine_type' => $this->fineType,
            'fine_value' => $this->fineValue,
            'fine_after_days' => $this->fineAfterDays,
            'protest_days' => $this->protestDays,
            'negativation_days' => $this->negativationDays,
            'write_off_days' => $this->writeOffDays,
            'messages' => $this->messages,
        ], fn ($value) => $value !== null && $value !== []);
    }
}
