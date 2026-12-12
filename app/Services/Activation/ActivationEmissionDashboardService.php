<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationFile;
use App\Support\Activation\DecimalScale;

/**
 * Agregação por documento (como emitido no XML).
 */
final class ActivationEmissionDashboardService
{
    /** @var array<string, int> */
    private array $byModel = [];

    /** @var array<string, int> */
    private array $byKind = [];

    /** @var array<string, int> */
    private array $byTpNf = [];

    /** @var array<string, int> */
    private array $byMonth = [];

    /** @var array<string, int> */
    private array $byCommercialClass = [];

    /** @var array<string, string> */
    private array $kindValue = [];

    /** @var array<string, string> */
    private array $classValue = [];

    /** @var array<string, string> */
    private array $monthValue = [];

    private string $entradaValue = '0.00';

    private string $saidaValue = '0.00';

    private int $noteCount = 0;

    private int $intrinsicFindingNotes = 0;

    private string $totalValue = '0.00';

    private ?string $periodMin = null;

    private ?string $periodMax = null;

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function consume(ActivationFile $file, array $normalized): void
    {
        $document = $normalized['document'] ?? [];
        $kind = (string) ($document['document_kind'] ?? 'unknown');
        $model = (string) ($document['model'] ?? '—');
        $tpNf = (string) ($document['tp_nf'] ?? '—');
        $issueDate = (string) ($document['issue_date'] ?? '');
        $month = strlen($issueDate) >= 7 ? substr($issueDate, 0, 7) : '—';

        $commercialClass = $this->commercialClassFromXml($normalized);

        $this->noteCount++;
        $this->byKind[$kind] = ($this->byKind[$kind] ?? 0) + 1;
        $this->byModel[$model] = ($this->byModel[$model] ?? 0) + 1;
        $this->byTpNf[$tpNf] = ($this->byTpNf[$tpNf] ?? 0) + 1;
        $this->byMonth[$month] = ($this->byMonth[$month] ?? 0) + 1;
        $this->byCommercialClass[$commercialClass] = ($this->byCommercialClass[$commercialClass] ?? 0) + 1;

        if (is_array($file->divergences) && $file->divergences !== []) {
            $this->intrinsicFindingNotes++;
        }

        $total = (string) ($normalized['totals']['total'] ?? '0');
        $this->totalValue = DecimalScale::sum([$this->totalValue, $total], 2);
        $this->kindValue[$kind] = DecimalScale::sum([$this->kindValue[$kind] ?? '0.00', $total], 2);
        $this->classValue[$commercialClass] = DecimalScale::sum([$this->classValue[$commercialClass] ?? '0.00', $total], 2);
        $this->monthValue[$month] = DecimalScale::sum([$this->monthValue[$month] ?? '0.00', $total], 2);

        if ($tpNf === '0') {
            $this->entradaValue = DecimalScale::sum([$this->entradaValue, $total], 2);
        } else {
            $this->saidaValue = DecimalScale::sum([$this->saidaValue, $total], 2);
        }

        if ($issueDate !== '') {
            $this->periodMin = $this->periodMin === null || $issueDate < $this->periodMin ? $issueDate : $this->periodMin;
            $this->periodMax = $this->periodMax === null || $issueDate > $this->periodMax ? $issueDate : $this->periodMax;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'note_count' => $this->noteCount,
            'chart_basis' => 'xml_values',
            'total_value' => $this->totalValue,
            'period' => ['min' => $this->periodMin, 'max' => $this->periodMax],
            'entrada_vs_saida' => [
                'entrada_value' => $this->entradaValue,
                'saida_value' => $this->saidaValue,
            ],
            'intrinsic_finding_notes' => $this->intrinsicFindingNotes,
            'intrinsic_finding_share' => $this->noteCount > 0
                ? bcdiv((string) $this->intrinsicFindingNotes, (string) $this->noteCount, 4)
                : '0.0000',
            'by_model' => $this->byModel,
            'by_kind' => $this->byKind,
            'by_tp_nf' => $this->byTpNf,
            'by_month' => $this->byMonth,
            'by_commercial_class' => $this->byCommercialClass,
            'charts' => [
                'by_model' => $this->chartFromCounts($this->byModel),
                'by_kind' => $this->chartFromMoney($this->kindValue),
                'by_month' => $this->chartFromMoney($this->sortedMoney($this->monthValue)),
                'by_commercial_class' => $this->chartFromMoney($this->classValue),
                'entrada_saida' => [
                    'categories' => ['Entrada', 'Saída'],
                    'data' => [(float) $this->entradaValue, (float) $this->saidaValue],
                ],
            ],
        ];
    }

    /**
     * Classe da nota pelo próprio XML (tpNF, modelo, CFOP, finalidade). Não usa filial do ERP.
     *
     * @param  array<string, mixed>  $normalized
     */
    private function commercialClassFromXml(array $normalized): string
    {
        $document = $normalized['document'] ?? [];
        $model = (string) ($document['model'] ?? '55');
        $finNfe = (string) ($document['fin_nfe'] ?? '1');
        $tpNf = (string) ($document['tp_nf'] ?? '1');
        $cfops = [];

        foreach ($normalized['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $cfop = (string) ($item['cfop'] ?? '');

            if ($cfop !== '') {
                $cfops[$cfop] = true;
            }
        }

        $remessa = ['5908', '5909', '6908', '6909', '5949', '6949'];

        foreach (array_keys($cfops) as $cfop) {
            if (in_array($cfop, $remessa, true)) {
                return 'remessa';
            }
        }

        if ($finNfe === '4') {
            return 'devolucao';
        }

        if ($model === '65') {
            return 'retail_candidate';
        }

        return $tpNf === '0' ? 'purchase_candidate' : 'sale_candidate';
    }

    /**
     * @param  array<string, int>  $counts
     * @return array{categories: list<string>, data: list<int>}
     */
    private function chartFromCounts(array $counts): array
    {
        return [
            'categories' => array_keys($counts),
            'data' => array_values($counts),
        ];
    }

    /**
     * @param  array<string, string>  $amounts
     * @return array<string, string>
     */
    private function sortedMoney(array $amounts): array
    {
        ksort($amounts);

        return $amounts;
    }

    /**
     * @param  array<string, string>  $amounts
     * @return array{categories: list<string>, data: list<float>}
     */
    private function chartFromMoney(array $amounts): array
    {
        return [
            'categories' => array_keys($amounts),
            'data' => array_map(static fn (string $amount): float => (float) $amount, array_values($amounts)),
        ];
    }
}
