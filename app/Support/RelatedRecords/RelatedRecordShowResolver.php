<?php

namespace App\Support\RelatedRecords;

use App\Models\Asset;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Inspection;
use App\Models\Maintenance;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Commercial\CommercialDocumentShowResolver;

final class RelatedRecordShowResolver
{
    public function __construct(
        private readonly CommercialDocumentShowResolver $commercialDocumentShowResolver,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function resolve(string $showType, string $recordId): ?array
    {
        return match ($showType) {
            'rental', 'sale', 'quotation', 'purchase', 'purchase_quote', 'service_order', 'ticket', 'negotiation', 'proposal' => $this->commercialDocument($recordId),
            'financial_title' => $this->financialTitle($recordId),
            'fiscal_document' => $this->fiscalDocument($recordId),
            'billing_cycle' => $this->billingCycle($recordId),
            'shipment', 'return' => $this->operationalMovement($recordId),
            'inspection' => $this->inspection($recordId),
            'maintenance' => $this->maintenance($recordId),
            'asset' => $this->asset($recordId),
            'product' => $this->product($recordId),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function commercialDocument(string $recordId): array
    {
        $document = CommercialDocument::query()->findOrFail($recordId);

        return $this->commercialDocumentShowResolver->resolve($document);
    }

    /**
     * @return array<string, mixed>
     */
    private function financialTitle(string $recordId): array
    {
        $title = FinancialTitle::query()
            ->with(['partner:id,name', 'commercialDocument:id,number,type', 'chartOfAccount:id,name', 'paymentMethod:id,name'])
            ->findOrFail($recordId);

        return [
            'mode' => 'modal',
            'panel' => 'financial_title',
            'title' => 'Detalhe do título',
            'props' => [
                'title' => $title,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fiscalDocument(string $recordId): array
    {
        $document = FiscalDocument::query()
            ->with(['partner:id,name', 'branch:id,name', 'commercialDocument:id,number,type'])
            ->findOrFail($recordId);

        return [
            'mode' => 'modal',
            'panel' => 'fiscal_document',
            'title' => 'Documento fiscal',
            'props' => [
                'document' => $document,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function billingCycle(string $recordId): array
    {
        $cycle = BillingCycle::query()
            ->with(['commercialDocument:id,number,type'])
            ->findOrFail($recordId);

        return [
            'mode' => 'modal',
            'panel' => 'billing_cycle',
            'title' => 'Ciclo de faturamento',
            'props' => [
                'cycle' => $cycle,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function operationalMovement(string $recordId): array
    {
        $movement = Shipment::query()->find($recordId)
            ?? ReturnEntry::query()->findOrFail($recordId);
        $movement->load(['originDocument:id,number,type', 'warehouse:id,name', 'branch:id,name', 'carrierParty.partner:id,name', 'items.product:id,name,sku']);

        return [
            'mode' => 'modal',
            'panel' => 'operational_movement',
            'title' => 'Movimento operacional',
            'props' => [
                'record' => $movement,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspection(string $recordId): array
    {
        $inspection = Inspection::query()
            ->with(['asset:id,serial_number,asset_tag', 'movement.document:id,number'])
            ->findOrFail($recordId);

        return [
            'mode' => 'modal',
            'panel' => 'inspection',
            'title' => 'Vistoria',
            'props' => [
                'inspection' => $inspection,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function maintenance(string $recordId): array
    {
        $maintenance = Maintenance::query()
            ->with(['asset:id,serial_number', 'commercialDocument:id,number,type'])
            ->findOrFail($recordId);

        return [
            'mode' => 'modal',
            'panel' => 'maintenance',
            'title' => 'Manutenção',
            'props' => [
                'maintenance' => $maintenance,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function asset(string $recordId): array
    {
        $asset = Asset::query()
            ->with(['warehouse', 'branch', 'assetType', 'product:id,name,sku'])
            ->findOrFail($recordId);

        return [
            'mode' => 'modal',
            'panel' => 'asset',
            'title' => 'Bem seriado',
            'props' => [
                'record' => $asset,
                'product' => $asset->product?->only(['id', 'name', 'sku']),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function product(string $recordId): array
    {
        $product = Product::query()->findOrFail($recordId);

        return [
            'mode' => 'navigate',
            'url' => route('products.edit', $product),
        ];
    }
}
