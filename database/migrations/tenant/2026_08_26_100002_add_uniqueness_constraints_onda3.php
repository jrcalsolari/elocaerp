<?php

use App\Models\Partner;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('foreign_document_key', 50)->nullable()->after('foreign_document')
                ->comment('Documento estrangeiro normalizado — chave de unicidade');
        });

        Partner::query()
            ->whereNotNull('foreign_document')
            ->whereNull('merged_into_id')
            ->cursor()
            ->each(function (Partner $partner): void {
                $key = UniqueKeyNormalizer::normalizeLookupName(
                    $partner->getRawOriginal('foreign_document') ?? $partner->foreign_document,
                );
                if ($key !== null) {
                    $partner->forceFill(['foreign_document_key' => strtoupper($key)])->saveQuietly();
                }
            });

        Schema::table('partners', function (Blueprint $table) {
            $table->unique('foreign_document_key', 'partners_foreign_document_key_unique');
        });

        Schema::table('service_activities', function (Blueprint $table) {
            $table->unique('service_code', 'service_activities_service_code_unique');
            $table->unique('nbs_code', 'service_activities_nbs_code_unique');
        });

        Schema::table('contract_templates', function (Blueprint $table) {
            $table->unique('name', 'contract_templates_name_unique');
        });

        Schema::table('price_tables', function (Blueprint $table) {
            $table->unique('name', 'price_tables_name_unique');
        });

        Schema::table('product_categories', function (Blueprint $table) {
            $table->unique(['parent_id', 'name'], 'product_categories_parent_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropUnique('product_categories_parent_name_unique');
        });

        Schema::table('price_tables', function (Blueprint $table) {
            $table->dropUnique('price_tables_name_unique');
        });

        Schema::table('contract_templates', function (Blueprint $table) {
            $table->dropUnique('contract_templates_name_unique');
        });

        Schema::table('service_activities', function (Blueprint $table) {
            $table->dropUnique('service_activities_service_code_unique');
            $table->dropUnique('service_activities_nbs_code_unique');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropUnique('partners_foreign_document_key_unique');
            $table->dropColumn('foreign_document_key');
        });
    }
};
