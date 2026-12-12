<?php

namespace App\Services\Cockpit;

use App\Services\Cockpit\Contracts\CockpitTabInterface;

abstract class AbstractCockpitTab implements CockpitTabInterface
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function widget(
        string $key,
        string $label,
        float|int $value,
        string $format = 'number',
        ?string $tone = null,
        ?string $drilldownScope = null,
        ?int $count = null,
        array $extra = [],
    ): array {
        return array_filter(array_merge([
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'count' => $count,
            'format' => $format,
            'tone' => $tone,
            'drilldownScope' => $drilldownScope,
        ], $extra), fn ($v) => $v !== null);
    }

    /**
     * @param  array<int, array<string, mixed>>  $widgets
     * @param  array<int, array<string, mixed>>  $charts
     * @param  array<int, array<string, mixed>>  $sections
     * @return array{tabId: string, widgets: array<int, array<string, mixed>>, charts: array<int, array<string, mixed>>, sections: array<int, array<string, mixed>>, loadedAt: string}
     */
    protected function payload(array $widgets, array $charts = [], array $sections = []): array
    {
        return [
            'tabId' => $this->id(),
            'widgets' => $widgets,
            'charts' => $charts,
            'sections' => $sections,
            'loadedAt' => now()->toIso8601String(),
        ];
    }

    protected function tenantReady(): bool
    {
        return tenancy()->initialized;
    }
}
