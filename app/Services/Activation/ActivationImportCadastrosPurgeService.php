<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\RecordOrigin;
use App\Models\Partner;
use App\Models\Product;

/**
 * Remove cadastros materializados pelo Implanter Agent para permitir reimportação didática (demo).
 */
final class ActivationImportCadastrosPurgeService
{
    /**
     * @return array{partners: int, products: int}
     */
    public function purge(): array
    {
        $partners = Partner::query()
            ->where('record_origin', RecordOrigin::ActivationImport)
            ->delete();

        $products = Product::query()
            ->where('record_origin', RecordOrigin::ActivationImport)
            ->delete();

        return [
            'partners' => (int) $partners,
            'products' => (int) $products,
        ];
    }
}
