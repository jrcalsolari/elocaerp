<?php

namespace App\Cnab;

final class BankCapability
{
    /**
     * @param  list<string>  $layouts
     * @param  list<string>  $features
     */
    public function __construct(
        public readonly string $bankCode,
        public readonly string $slug,
        public readonly string $name,
        public readonly array $layouts,
        public readonly array $features,
        public readonly bool $remittance,
        public readonly bool $return,
        public readonly bool $boleto,
        public readonly bool $pendingLayout = false,
        public readonly bool $supportsInterestPercentMonth = true,
        public readonly bool $supportsInterestDailyValue = true,
        public readonly bool $supportsFinePercent = true,
        public readonly bool $supportsProtest = true,
        public readonly bool $supportsNegativation = false,
        public readonly bool $supportsPixY03 = false,
        public readonly array $requiredAccountFields = [],
    ) {}

    public function supportsLayout(string $layout): bool
    {
        return in_array($layout, $this->layouts, true);
    }

    public function supportsFeature(string $feature): bool
    {
        return in_array($feature, $this->features, true);
    }
}
