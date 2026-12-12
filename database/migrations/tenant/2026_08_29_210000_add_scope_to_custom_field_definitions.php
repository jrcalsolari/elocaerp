<?php

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_field_definitions', function (Blueprint $table) {
            $table->dropUnique(['entity_type', 'key']);
        });

        Schema::table('custom_field_definitions', function (Blueprint $table) {
            $table->string('scope', 50)->nullable()->after('entity_type')
                ->comment('Escopo do campo (papel de parceiro ou tipo de título financeiro)');
            $table->unique(['entity_type', 'scope', 'key'], 'custom_field_definitions_entity_scope_key_unique');
        });

        DB::table('custom_field_definitions')
            ->where('entity_type', EntityType::Partner->value)
            ->whereNull('scope')
            ->update(['scope' => FormRequiredScope::Generic->value]);

        Schema::table('financial_titles', function (Blueprint $table) {
            $table->json('custom_fields')->nullable()->after('notes')
                ->comment('Campos personalizados (EAV) serializados em JSON');
        });
    }

    public function down(): void
    {
        Schema::table('financial_titles', function (Blueprint $table) {
            $table->dropColumn('custom_fields');
        });

        Schema::table('custom_field_definitions', function (Blueprint $table) {
            $table->dropUnique('custom_field_definitions_entity_scope_key_unique');
            $table->dropColumn('scope');
            $table->unique(['entity_type', 'key']);
        });
    }
};
