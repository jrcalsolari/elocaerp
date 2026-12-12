<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Support\Activation\DecimalScale;

final class ActivationStrategicInsightsService
{
    /** @var array<string, string> */
    private array $partnerTotals = [];

    /** @var array<string, int> */
    private array $ufFlow = [];

    /** @var array<string, string> */
    private array $calendarValue = [];

    private string $batchTotal = '0.00';

    private int $highFreightNotes = 0;

    private int $noteCount = 0;

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function consume(array $normalized): void
    {
        $this->noteCount++;
        $total = (string) ($normalized['totals']['total'] ?? '0');
        $this->batchTotal = DecimalScale::sum([$this->batchTotal, $total], 2);

        $freight = (string) ($normalized['totals']['freight_amount'] ?? '0');
        if (bccomp($total, '0', 2) > 0 && bccomp($freight, '0', 2) > 0) {
            $ratio = bcdiv($freight, $total, 4);
            if (bccomp($ratio, '0.30', 4) >= 0) {
                $this->highFreightNotes++;
            }
        }

        $issueDate = (string) ($normalized['document']['issue_date'] ?? '');
        if (strlen($issueDate) >= 7) {
            $month = substr($issueDate, 0, 7);
            $this->calendarValue[$month] = DecimalScale::sum([
                $this->calendarValue[$month] ?? '0.00',
                $total,
            ], 2);
        }

        $issuerDoc = (string) ($normalized['participants']['issuer']['document'] ?? '—');
        $this->partnerTotals[$issuerDoc] = DecimalScale::sum([
            $this->partnerTotals[$issuerDoc] ?? '0.00',
            $total,
        ], 2);

        $uf = (string) ($normalized['participants']['issuer']['address']['state'] ?? '');
        if ($uf !== '') {
            $this->ufFlow[$uf] = ($this->ufFlow[$uf] ?? 0) + 1;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        arsort($this->partnerTotals);
        $topDoc = array_key_first($this->partnerTotals);
        $topShare = '0.0000';
        if ($topDoc !== null && bccomp($this->batchTotal, '0', 2) > 0) {
            $topShare = bcdiv($this->partnerTotals[$topDoc], $this->batchTotal, 4);
        }

        return [
            'concentration' => [
                'top_partner_document' => $topDoc,
                'top_partner_share' => $topShare,
            ],
            'anomalies' => [
                'high_freight_ratio_notes' => $this->highFreightNotes,
            ],
            'uf_map' => $this->ufFlow,
            'calendar' => [
                'by_month_value' => $this->calendarValue,
                'chart' => $this->calendarChart(),
            ],
            'note_count' => $this->noteCount,
            'batch_total' => $this->batchTotal,
            'narrative_hint' => $this->buildHint($topShare),
        ];
    }

    /**
     * @return array{categories: list<string>, data: list<float>}
     */
    private function calendarChart(): array
    {
        ksort($this->calendarValue);

        return [
            'categories' => array_keys($this->calendarValue),
            'data' => array_map(fn (string $v) => (float) $v, array_values($this->calendarValue)),
        ];
    }

    private function buildHint(string $topShare): string
    {
        if (bccomp($topShare, '0.60', 4) >= 0) {
            return 'Alta concentração de valor em poucos emitentes — valide contratos e cadastros antes do go-live.';
        }

        if ($this->highFreightNotes > 0) {
            return "{$this->highFreightNotes} nota(s) com frete acima de 30% do total — revisar logística e CFOP.";
        }

        return 'Mix tributário distribuído sem concentração extrema no período analisado.';
    }
}
