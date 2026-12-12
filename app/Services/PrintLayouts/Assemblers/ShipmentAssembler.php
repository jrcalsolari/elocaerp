<?php

namespace App\Services\PrintLayouts\Assemblers;

use App\Models\Shipment;

class ShipmentAssembler extends BasePrintAssembler
{
    /**
     * @return array<string, mixed>
     */
    public function fromShipment(Shipment $shipment): array
    {
        $shipment->loadMissing([
            'document.parties.partner.addresses',
            'warehouse',
            'branch',
            'carrier',
            'items.product',
            'items.asset',
        ]);

        $customer = $shipment->document?->parties
            ?->first(fn ($party) => in_array($party->role, ['customer', 'client'], true))
            ?->partner;

        $data = $this->baseContext($shipment->branch, $customer);

        $data['documento'] = [
            'numero' => $shipment->document?->number ?? (string) $shipment->uuid,
            'tipo' => 'Romaneio de envio',
            'status' => (string) ($shipment->status ?? ''),
            'emissao' => $this->date($shipment->occurred_at),
            'previsto' => $this->date($shipment->scheduled_date),
            'observacoes' => $shipment->notes ?? '',
            'deposito' => $shipment->warehouse?->name ?? '',
        ];

        $data['locacao'] = [
            'numero' => $shipment->document?->number ?? '',
            'inicio' => $this->date($shipment->document?->start_date),
            'fim' => $this->date($shipment->document?->end_date),
        ];

        $data['transportadora'] = [
            'nome' => $shipment->carrier?->name ?? '',
            'documento' => $shipment->carrier?->document ?? '',
        ];

        $data['items'] = $shipment->items->map(function ($item) {
            $serial = $item->asset?->serial_number ?? $item->asset?->asset_tag ?? '';
            $description = $item->product?->name ?? '—';

            if ($serial !== '') {
                $description = $description === '—'
                    ? $serial
                    : $description.' · '.$serial;
            }

            return [
                'codigo' => $item->product?->sku ?? '',
                'descricao' => $description,
                'unidade' => $item->product?->unit ?? '',
                'quantidade' => is_numeric($item->quantity) ? (float) $item->quantity : $item->quantity,
                'serie' => $serial,
            ];
        })->values()->all();

        return $data;
    }
}
