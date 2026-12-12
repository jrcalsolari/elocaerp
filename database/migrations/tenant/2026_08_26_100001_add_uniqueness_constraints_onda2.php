<?php

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('sku_key', 50)->nullable()->after('sku')
                ->comment('SKU normalizado (uppercase) — chave de unicidade por is_service');
            $table->string('gtin_key', 14)->nullable()->after('gtin')
                ->comment('GTIN/EAN apenas dígitos — chave de unicidade');
        });

        Product::query()->whereNotNull('sku')->cursor()->each(function (Product $product): void {
            $skuKey = UniqueKeyNormalizer::normalizeSku($product->getRawOriginal('sku') ?? $product->sku);
            $gtinKey = UniqueKeyNormalizer::normalizeGtin($product->getRawOriginal('gtin') ?? $product->gtin);
            $product->forceFill(['sku_key' => $skuKey, 'gtin_key' => $gtinKey])->saveQuietly();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unique(['is_service', 'sku_key'], 'products_is_service_sku_key_unique');
            $table->unique('gtin_key', 'products_gtin_key_unique');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('sku_key', 50)->nullable()->after('sku')
                ->comment('SKU normalizado — único no tenant quando preenchido');
        });

        ProductVariant::query()->whereNotNull('sku')->cursor()->each(function (ProductVariant $variant): void {
            $skuKey = UniqueKeyNormalizer::normalizeSku($variant->getRawOriginal('sku') ?? $variant->sku);
            $variant->forceFill(['sku_key' => $skuKey])->saveQuietly();
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->unique('sku_key', 'product_variants_sku_key_unique');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->string('document_digits', 14)->nullable()->after('document')
                ->comment('CNPJ apenas dígitos — chave de unicidade');
        });

        Branch::query()->whereNotNull('document')->cursor()->each(function (Branch $branch): void {
            $digits = BrazilianInputNormalizer::digitsOnly($branch->getRawOriginal('document') ?? $branch->document);
            if ($digits !== null && $digits !== '') {
                $branch->forceFill(['document_digits' => $digits])->saveQuietly();
            }
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->unique('document_digits', 'branches_document_digits_unique');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->string('asset_tag_key', 50)->nullable()->after('asset_tag')
                ->comment('Etiqueta patrimonial normalizada — única no tenant');
        });

        Asset::query()->whereNotNull('asset_tag')->cursor()->each(function (Asset $asset): void {
            $tagKey = UniqueKeyNormalizer::normalizeAssetTag($asset->getRawOriginal('asset_tag') ?? $asset->asset_tag);
            $asset->forceFill(['asset_tag_key' => $tagKey])->saveQuietly();
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->unique('asset_tag_key', 'assets_asset_tag_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropUnique('assets_asset_tag_key_unique');
            $table->dropColumn('asset_tag_key');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique('branches_document_digits_unique');
            $table->dropColumn('document_digits');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique('product_variants_sku_key_unique');
            $table->dropColumn('sku_key');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_is_service_sku_key_unique');
            $table->dropUnique('products_gtin_key_unique');
            $table->dropColumn(['sku_key', 'gtin_key']);
        });
    }
};
