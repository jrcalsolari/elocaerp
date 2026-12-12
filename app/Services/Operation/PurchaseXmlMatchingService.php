<?php

namespace App\Services\Operation;

use App\Models\Ncm;
use App\Models\Partner;
use App\Models\Product;
use App\Support\Brazilian\BrazilianInputNormalizer;

class PurchaseXmlMatchingService
{
    /**
     * @param  array<string, mixed>  $issuer
     */
    public function resolveSupplier(array $issuer): Partner
    {
        $digits = BrazilianInputNormalizer::digitsOnly($issuer['document'] ?? '') ?? '';

        if ($digits !== '') {
            $existing = Partner::query()->where('document_digits', $digits)->first();
            if ($existing) {
                if (! $existing->is_supplier) {
                    $existing->update(['is_supplier' => true]);
                }

                return $existing->fresh();
            }
        }

        return Partner::query()->create([
            'type' => strlen($digits) === 11 ? 'pf' : 'pj',
            'name' => $issuer['name'] ?: 'Fornecedor importado',
            'legal_name' => $issuer['name'] ?: null,
            'trade_name' => $issuer['trade_name'] ?: null,
            'document' => $issuer['document'] ?: null,
            'email' => $issuer['email'] ?: null,
            'state_registration' => $issuer['state_registration'] ?: null,
            'is_supplier' => true,
            'status' => 'active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $carrier
     */
    public function resolveCarrier(array $carrier): ?Partner
    {
        $digits = BrazilianInputNormalizer::digitsOnly($carrier['document'] ?? '') ?? '';

        if ($digits === '') {
            return null;
        }

        $existing = Partner::query()->where('document_digits', $digits)->first();
        if ($existing) {
            if (! $existing->is_carrier) {
                $existing->update(['is_carrier' => true]);
            }

            return $existing->fresh();
        }

        return Partner::query()->create([
            'type' => strlen($digits) === 11 ? 'pf' : 'pj',
            'name' => $carrier['name'] ?: 'Transportadora importada',
            'legal_name' => $carrier['name'] ?: null,
            'document' => $carrier['document'] ?: null,
            'state_registration' => $carrier['state_registration'] ?: null,
            'is_carrier' => true,
            'status' => 'active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function resolveProduct(array $item): Product
    {
        $strategy = config('purchase_xml_import.product_match_strategy', 'code');

        $product = $this->findProduct($item, $strategy);

        if ($product) {
            return $product;
        }

        $sku = $item['supplier_code'] ?: ('XML-'.substr(md5($item['description']), 0, 8));

        return Product::query()->create([
            'sku' => $sku,
            'name' => $item['description'] ?: $sku,
            'unit' => $item['unit'] ?: 'UN',
            'gtin' => $this->validGtin($item['barcode'] ?? '') ? $item['barcode'] : null,
            'ncm_id' => $this->resolveNcmId($item['ncm'] ?? ''),
            'cost_price' => $item['unit_price'] ?? 0,
            'sale_price' => 0,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
        ]);
    }

    private function resolveNcmId(string $ncm): ?string
    {
        $digits = preg_replace('/\D/', '', $ncm) ?? '';
        if (strlen($digits) < 8) {
            return null;
        }

        return Ncm::query()->where('code', 'like', substr($digits, 0, 8).'%')->value('id');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function findProduct(array $item, string $strategy): ?Product
    {
        $barcode = $item['barcode'] ?? '';
        if ($this->validGtin($barcode)) {
            $byGtin = Product::query()->where('gtin_key', BrazilianInputNormalizer::digitsOnly($barcode))->first();
            if ($byGtin) {
                return $byGtin;
            }
        }

        $code = trim((string) ($item['supplier_code'] ?? ''));
        if ($code !== '' && in_array($strategy, ['code', 'code_and_name'], true)) {
            $bySku = Product::query()->where('sku_key', mb_strtolower($code))->first();
            if ($bySku) {
                return $bySku;
            }
        }

        if (in_array($strategy, ['name', 'code_and_name'], true) && ($item['description'] ?? '') !== '') {
            return Product::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($item['description'])])
                ->first();
        }

        return null;
    }

    private function validGtin(string $barcode): bool
    {
        $digits = BrazilianInputNormalizer::digitsOnly($barcode) ?? '';

        return in_array(strlen($digits), [8, 12, 13, 14], true);
    }
}
