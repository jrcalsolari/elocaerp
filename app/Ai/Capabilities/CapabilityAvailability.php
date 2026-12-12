<?php

namespace App\Ai\Capabilities;

final class CapabilityAvailability
{
    private function __construct(
        public readonly bool $available,
        public readonly ?string $reason = null,
    ) {}

    public static function available(): self
    {
        return new self(true);
    }

    public static function unavailable(string $reason): self
    {
        return new self(false, $reason);
    }
}
