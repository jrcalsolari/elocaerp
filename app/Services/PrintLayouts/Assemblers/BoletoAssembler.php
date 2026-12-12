<?php

namespace App\Services\PrintLayouts\Assemblers;

use App\Models\BankSlip;
use App\Models\FinancialTitle;
use Illuminate\Support\Collection;

class BoletoAssembler extends BasePrintAssembler
{
    /**
     * @param  Collection<int, FinancialTitle>  $titles
     * @return array<string, mixed>
     */
    public function fromTitles(Collection $titles): array
    {
        $first = $titles->first();
        $first?->loadMissing(['partner.addresses', 'bankSlips']);

        $currentSlip = $first?->bankSlips
            ?->first(fn (BankSlip $slip) => $slip->is_current)
            ?? $first?->bankSlips?->first();

        $data = $this->baseContext(null, $first?->partner);

        $data['boleto'] = [
            'nosso_numero' => $currentSlip?->our_number ?? '',
            'linha' => $currentSlip?->digitable_line ?? '',
            'barcode' => $currentSlip?->barcode ?? '',
            'quantidade' => (string) $titles->count(),
        ];

        if ($first) {
            $data['titulo'] = $this->mapTitle($first);
            $data['documento'] = [
                'numero' => $currentSlip?->document_number ?? $data['titulo']['numero'],
                'emissao' => $this->date($first->issue_date ?? now()),
                'observacoes' => $first->notes ?? '',
            ];
        }

        $data['totais'] = [
            'total' => $this->money($titles->sum(fn (FinancialTitle $title) => (float) $title->amount)),
        ];

        $data['titles'] = $titles->map(function (FinancialTitle $title) {
            $slip = $title->bankSlips
                ?->first(fn (BankSlip $item) => $item->is_current)
                ?? $title->bankSlips?->first();

            $mapped = $this->mapTitle($title);

            return [
                'descricao' => $mapped['descricao'] ?: '—',
                'numero' => $mapped['numero'],
                'vencimento' => $mapped['vencimento'],
                'valor' => $mapped['valor'],
                'saldo' => $mapped['saldo'],
                'status' => $mapped['status'],
                'parcela' => $mapped['parcela_label'],
                'nosso_numero' => $slip?->our_number ?? '',
                'linha_digitavel' => $slip?->digitable_line ?? '',
            ];
        })->values()->all();

        return $data;
    }
}
