<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Support\Activation\ActivationFreightModeLabels;
use App\Support\Activation\DecimalScale;

final class ActivationLogisticsAnalyticsService
{
    private int $notesWithFreight = 0;

    private int $noteCount = 0;

    private string $freightTotal = '0.00';

    private string $insuranceTotal = '0.00';

    private string $discountTotal = '0.00';

    private string $otherTotal = '0.00';

    private string $ipiTotal = '0.00';

    private string $nfTotal = '0.00';

    private string $subtotalSum = '0.00';

    private int $cteNotes = 0;

    private string $cteValue = '0.00';

    /** @var array<string, array{count: int, freight: string}> */
    private array $byFreteMode = [];

    /** @var array<string, array{label: string, count: int, freight: string}> */
    private array $carriers = [];

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function consume(array $normalized): void
    {
        $this->noteCount++;
        $kind = (string) ($normalized['document']['document_kind'] ?? '');
        if ($kind === 'cte') {
            $this->cteNotes++;
        }

        $totals = $normalized['totals'] ?? [];
        $freight = (string) ($totals['freight_amount'] ?? '0');
        $insurance = (string) ($totals['insurance'] ?? '0');
        $discount = (string) ($totals['discount'] ?? '0');
        $other = (string) ($totals['other'] ?? '0');
        $ipi = (string) ($totals['ipi'] ?? '0');
        $total = (string) ($totals['total'] ?? '0');
        $subtotal = (string) ($totals['subtotal'] ?? $total);

        $this->subtotalSum = DecimalScale::sum([$this->subtotalSum, $subtotal], 2);
        if ($kind === 'cte') {
            $this->cteValue = DecimalScale::sum([$this->cteValue, $total], 2);
        }

        $this->freightTotal = DecimalScale::sum([$this->freightTotal, $freight], 2);
        $this->insuranceTotal = DecimalScale::sum([$this->insuranceTotal, $insurance], 2);
        $this->discountTotal = DecimalScale::sum([$this->discountTotal, $discount], 2);
        $this->otherTotal = DecimalScale::sum([$this->otherTotal, $other], 2);
        $this->ipiTotal = DecimalScale::sum([$this->ipiTotal, $ipi], 2);
        $this->nfTotal = DecimalScale::sum([$this->nfTotal, $total], 2);

        if (bccomp($freight, '0', 2) > 0) {
            $this->notesWithFreight++;
        }

        $transport = $normalized['transport'] ?? [];
        $mode = (string) ($transport['mod_frete'] ?? '');
        $label = ActivationFreightModeLabels::label($mode);
        $this->byFreteMode[$label] ??= ['count' => 0, 'freight' => '0.00'];
        $this->byFreteMode[$label]['count']++;
        $this->byFreteMode[$label]['freight'] = DecimalScale::sum([$this->byFreteMode[$label]['freight'], $freight], 2);

        $carrier = is_array($transport['carrier'] ?? null) ? $transport['carrier'] : null;
        if ($carrier !== null) {
            $doc = (string) ($carrier['document'] ?? '');
            if ($doc !== '') {
                $name = (string) ($carrier['name'] ?? $doc);
                $this->carriers[$doc] ??= ['label' => $name, 'count' => 0, 'freight' => '0.00'];
                $this->carriers[$doc]['count']++;
                $this->carriers[$doc]['freight'] = DecimalScale::sum([$this->carriers[$doc]['freight'], $freight], 2);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $avgFreight = $this->noteCount > 0
            ? bcdiv($this->freightTotal, (string) $this->noteCount, 2)
            : '0.00';

        return [
            'note_count' => $this->noteCount,
            'notes_with_freight' => $this->notesWithFreight,
            'freight_share_of_nf' => bccomp($this->nfTotal, '0', 2) > 0
                ? bcdiv($this->freightTotal, $this->nfTotal, 4)
                : '0.0000',
            'freight_avg' => $avgFreight,
            'cte' => [
                'notes' => $this->cteNotes,
                'total' => $this->cteValue,
            ],
            'composition' => [
                'subtotal' => $this->subtotalSum,
                'freight' => $this->freightTotal,
                'insurance' => $this->insuranceTotal,
                'discount' => $this->discountTotal,
                'other' => $this->otherTotal,
                'ipi' => $this->ipiTotal,
                'nf_total' => $this->nfTotal,
            ],
            'by_frete_mode' => $this->byFreteMode,
            'top_carriers' => $this->topCarriers(15),
            'charts' => [
                'frete_mode' => [
                    'categories' => array_keys($this->byFreteMode),
                    'data' => array_map(
                        fn (array $row) => (float) $row['freight'],
                        array_values($this->byFreteMode),
                    ),
                ],
                'waterfall' => [
                    'categories' => ['Frete', 'Seguro', 'Desconto', 'Outros', 'IPI'],
                    'data' => [
                        (float) $this->freightTotal,
                        (float) $this->insuranceTotal,
                        -1 * (float) $this->discountTotal,
                        (float) $this->otherTotal,
                        (float) $this->ipiTotal,
                    ],
                ],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function topCarriers(int $limit): array
    {
        $rows = [];
        foreach ($this->carriers as $doc => $row) {
            $rows[] = ['document' => $doc, ...$row];
        }
        usort($rows, fn (array $a, array $b) => bccomp($b['freight'], $a['freight'], 2));

        return array_slice($rows, 0, $limit);
    }
}
