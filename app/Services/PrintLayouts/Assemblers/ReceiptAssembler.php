<?php

namespace App\Services\PrintLayouts\Assemblers;

use App\Models\FinancialTitle;
use Illuminate\Support\Collection;

class ReceiptAssembler extends BasePrintAssembler
{
    /**
     * @return array<string, mixed>
     */
    public function fromTitle(FinancialTitle $title, Collection $settlements, float $totalReceived): array
    {
        $title->loadMissing('partner.addresses');

        $data = $this->baseContext(null, $title->partner);
        $mapped = $this->mapTitle($title);

        $data['titulo'] = $mapped;
        $data['recibo'] = [
            'total_recebido' => $this->money($totalReceived),
            'saldo_aberto' => $this->money(max(0, (float) $title->amount - $totalReceived)),
            'data' => $this->date(now()),
        ];
        $data['documento'] = [
            'numero' => $mapped['numero'],
            'emissao' => $this->date(now()),
            'observacoes' => $title->notes ?? '',
        ];
        $data['totais'] = [
            'total' => $this->money($totalReceived),
        ];
        $data['settlements'] = $settlements->map(fn ($settlement) => [
            'data' => $this->date($settlement->settled_at),
            'valor' => $this->money($settlement->amount),
            'forma' => $settlement->paymentMethod?->name ?? '—',
            'conta' => $settlement->financialAccount?->name ?? '—',
            'observacoes' => $settlement->notes ?? '',
        ])->values()->all();

        return $data;
    }
}
