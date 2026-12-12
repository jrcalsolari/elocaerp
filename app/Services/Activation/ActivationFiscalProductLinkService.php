<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationFile;
use App\Models\ActivationProposal;
use App\Models\FiscalDocumentItem;
use App\Models\Product;
use App\Support\UniqueKeyNormalizer;

final class ActivationFiscalProductLinkService
{
    public function linkApprovedProduct(ActivationProposal $proposal, Product $product): void
    {
        if ($proposal->activation_file_id === null) {
            return;
        }

        $file = ActivationFile::query()->find($proposal->activation_file_id);

        if ($file?->fiscal_document_id === null || ! is_array($file->normalized)) {
            return;
        }

        $payload = $proposal->payload;
        $payloadGtin = UniqueKeyNormalizer::normalizeGtin($payload['gtin'] ?? null);
        $supplierCode = (string) ($payload['supplier_code'] ?? '');

        $fiscalItems = FiscalDocumentItem::query()
            ->where('fiscal_document_id', $file->fiscal_document_id)
            ->orderBy('id')
            ->get();

        foreach ($file->normalized['items'] ?? [] as $index => $item) {
            $lineGtin = UniqueKeyNormalizer::normalizeGtin($item['barcode'] ?? null);
            $lineCode = (string) ($item['supplier_code'] ?? '');

            $matches = ($payloadGtin !== null && $lineGtin === $payloadGtin)
                || ($supplierCode !== '' && $lineCode === $supplierCode)
                || strcasecmp(trim((string) ($item['description'] ?? '')), trim((string) ($payload['name'] ?? $product->name))) === 0;

            if (! $matches) {
                continue;
            }

            $fiscalItem = $fiscalItems->get($index);

            if ($fiscalItem !== null && $fiscalItem->product_id === null) {
                $fiscalItem->update(['product_id' => $product->id]);
            }
        }
    }
}
