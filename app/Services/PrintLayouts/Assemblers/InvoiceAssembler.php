<?php

namespace App\Services\PrintLayouts\Assemblers;

use App\Models\FinancialTitle;

class InvoiceAssembler extends BasePrintAssembler
{
    /**
     * @return array<string, mixed>
     */
    public function fromTitle(FinancialTitle $title): array
    {
        $title->loadMissing(['partner.addresses', 'commercialDocument']);

        $data = $this->baseContext(null, $title->partner);
        $mapped = $this->mapTitle($title);

        $data['titulo'] = $mapped;
        $data['documento'] = [
            'numero' => $title->commercialDocument?->number ?? $mapped['numero'],
            'emissao' => $this->date($title->issue_date ?? $title->due_date),
            'observacoes' => $title->notes ?? '',
        ];
        $data['totais'] = [
            'valor' => $mapped['valor'],
            'pago' => $mapped['pago'],
            'saldo' => $mapped['saldo'],
            'total' => $mapped['valor'],
        ];
        $data['items'] = [[
            'codigo' => '',
            'descricao' => $title->description ?? '—',
            'unidade' => '',
            'quantidade' => 1,
            'valor_unitario' => $title->amount,
            'desconto' => $title->discount_amount ?? 0,
            'total' => $title->amount,
        ]];

        return $data;
    }
}
