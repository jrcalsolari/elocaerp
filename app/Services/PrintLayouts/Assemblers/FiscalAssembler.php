<?php

namespace App\Services\PrintLayouts\Assemblers;

use App\Models\FiscalDocument;

class FiscalAssembler extends BasePrintAssembler
{
    /**
     * @return array<string, mixed>
     */
    public function fromDocument(FiscalDocument $document): array
    {
        $document->loadMissing(['partner.addresses', 'branch', 'items', 'commercialDocument']);

        $data = $this->baseContext($document->branch, $document->partner);

        $data['fiscal'] = [
            'tipo' => $this->fiscalTypeLabel($document->type),
            'status' => (string) ($document->status ?? ''),
            'numero' => $document->number ?? '—',
            'serie' => (string) ($document->series ?? ''),
            'modelo' => (string) ($document->model ?? ''),
            'chave' => $document->access_key ?? '',
            'protocolo' => $document->protocol ?? '',
            'emissao' => $this->date($document->issue_date),
            'competencia' => $this->date($document->competence_date),
            'vencimento' => $this->date($document->due_date),
            'autorizado_em' => $document->authorized_at?->format('d/m/Y H:i') ?? '',
        ];

        $data['documento'] = [
            'numero' => $document->number ?? $document->commercialDocument?->number ?? '—',
            'emissao' => $this->date($document->issue_date),
            'observacoes' => '',
        ];

        $data['totais'] = [
            'subtotal' => $this->money($document->subtotal ?? 0),
            'impostos' => $this->money($document->tax_total ?? 0),
            'bruto' => $this->money($document->gross_amount ?? $document->total),
            'retencao' => $this->money($document->withholding_amount ?? 0),
            'liquido' => $this->money($document->net_amount ?? $document->total),
            'total' => $this->money($document->total),
        ];

        $data['fiscal_items'] = $document->items->map(fn ($item) => [
            'descricao' => $item->description ?? '—',
            'quantidade' => $item->quantity,
            'valor_unitario' => $item->unit_price,
            'total' => $item->total ?? $item->unit_price ?? 0,
            'ncm' => $item->ncm ?? '',
            'cfop' => $item->cfop ?? '',
            'unidade' => $item->u_trib ?? '',
        ])->values()->all();

        return $data;
    }
}
