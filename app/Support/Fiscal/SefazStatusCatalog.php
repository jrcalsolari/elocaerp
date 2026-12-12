<?php

namespace App\Support\Fiscal;

final class SefazStatusCatalog
{
    /**
     * @return array<string, array{title: string, summary: string, erp_actions: list<string>, specialist_agents: list<string>}>
     */
    public function all(): array
    {
        /** @var array<string, array<string, mixed>> $hints */
        $hints = config('fiscal.sefaz_status_hints', []);

        return $hints;
    }

    /**
     * @return array{code: string, title: string, summary: string, erp_actions: list<string>, specialist_agents: list<string>}|null
     */
    public function explain(?string $statusCode): ?array
    {
        $code = trim((string) $statusCode);

        if ($code === '') {
            return null;
        }

        $entry = $this->all()[$code] ?? null;

        if (! is_array($entry)) {
            return null;
        }

        return [
            'code' => $code,
            'title' => (string) ($entry['title'] ?? "cStat {$code}"),
            'summary' => (string) ($entry['summary'] ?? ''),
            'erp_actions' => array_values(array_filter(
                $entry['erp_actions'] ?? [],
                fn ($line) => is_string($line) && $line !== '',
            )),
            'specialist_agents' => array_values(array_filter(
                $entry['specialist_agents'] ?? [],
                fn ($key) => is_string($key) && $key !== '',
            )),
        ];
    }
}
