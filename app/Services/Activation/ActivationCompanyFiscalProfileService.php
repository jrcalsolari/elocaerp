<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationProject;

final class ActivationCompanyFiscalProfileService
{
    /** @var array<string, array{crt: array<string, int>, notes: int, name: string}> */
    private array $branches = [];

    /** @var array<string, int> */
    private array $kindMix = [];

    /** @var array<string, int> */
    private array $natOpCounts = [];

    private int $nfceCount = 0;

    private int $totalNotes = 0;

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function consume(array $normalized): void
    {
        $this->totalNotes++;

        $issuer = $normalized['participants']['issuer'] ?? [];
        $doc = (string) ($issuer['document'] ?? '');
        if ($doc !== '') {
            $crt = (string) ($issuer['crt'] ?? 'unknown');
            $this->branches[$doc] ??= [
                'name' => (string) ($issuer['name'] ?? $doc),
                'notes' => 0,
                'crt' => [],
            ];
            $this->branches[$doc]['notes']++;
            $this->branches[$doc]['crt'][$crt] = ($this->branches[$doc]['crt'][$crt] ?? 0) + 1;
        }

        $kind = (string) ($normalized['document']['document_kind'] ?? 'unknown');
        $this->kindMix[$kind] = ($this->kindMix[$kind] ?? 0) + 1;

        if ($kind === 'nfce') {
            $this->nfceCount++;
        }

        $natOp = trim((string) ($normalized['document']['nature'] ?? ''));
        if ($natOp !== '') {
            $key = mb_substr($natOp, 0, 80);
            $this->natOpCounts[$key] = ($this->natOpCounts[$key] ?? 0) + 1;
        }
    }

    public function finalize(ActivationProject $project): void
    {
        // Reservado para futuras correlações com escopo do tenant.
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $branches = [];

        foreach ($this->branches as $document => $row) {
            $dominantCrt = $this->dominantCrt($row['crt']);
            $regimeLabel = $this->crtLabel($dominantCrt);
            $branchRow = [
                'document' => $document,
                'name' => $row['name'],
                'notes' => $row['notes'],
                'crt_histogram' => $row['crt'],
                'crt_observed' => $dominantCrt,
                'tax_regime_label' => $regimeLabel,
                'crt_inconsistent' => count($row['crt']) > 1,
            ];
            $branches[] = $branchRow;
        }

        arsort($this->natOpCounts);
        $topNatOp = array_slice($this->natOpCounts, 0, 5, true);

        return [
            'branches' => $branches,
            'business_mix' => $this->kindMix,
            'regime_summary' => $this->summarizeRegimes($branches),
            'top_nat_op' => $topNatOp,
            'indicators' => [
                'strong_retail' => $this->totalNotes > 0 && ($this->nfceCount / $this->totalNotes) >= 0.15,
                'nfce_share' => $this->totalNotes > 0
                    ? bcdiv((string) $this->nfceCount, (string) $this->totalNotes, 4)
                    : '0.0000',
            ],
            'conflicts' => [],
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, int>  $histogram
     */
    private function dominantCrt(array $histogram): ?string
    {
        if ($histogram === []) {
            return null;
        }

        arsort($histogram);

        $key = array_key_first($histogram);

        return $key !== null ? (string) $key : null;
    }

    private function crtLabel(?string $crt): ?string
    {
        return match ($crt) {
            '1' => 'simples_nacional',
            '2' => 'simples_excesso',
            '3' => 'regime_normal',
            default => null,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $branches
     * @return array<string, int>
     */
    private function summarizeRegimes(array $branches): array
    {
        $summary = [];
        foreach ($branches as $branch) {
            $label = (string) ($branch['tax_regime_label'] ?? 'unknown');
            $summary[$label] = ($summary[$label] ?? 0) + (int) ($branch['notes'] ?? 0);
        }

        return $summary;
    }
}
