<?php

namespace App\Services\Field;

use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldLimits;
use Illuminate\Validation\ValidationException;

final class FieldRoutingQuotaService
{
    public function __construct(private readonly TenantSettingService $settings) {}

    /**
     * @return array{month: string, used: int, quota: int, remaining: int}
     */
    public function usage(): array
    {
        $monthKey = $this->monthKey();
        $used = (int) $this->settings->get($monthKey, 0);
        $quota = FieldLimits::SIMPLE_ROUTING_MONTHLY_QUOTA;

        return [
            'month' => now()->format('Y-m'),
            'used' => $used,
            'quota' => $quota,
            'remaining' => max(0, $quota - $used),
        ];
    }

    public function consume(int $count = 1): void
    {
        $usage = $this->usage();
        if ($usage['quota'] < $usage['used'] + $count) {
            throw ValidationException::withMessages([
                'quota' => ['Cota mensal de roteirização esgotada.'],
            ]);
        }

        $this->settings->set($this->monthKey(), $usage['used'] + $count);
    }

    private function monthKey(): string
    {
        return 'field.routing.usage.'.now()->format('Y-m');
    }
}
