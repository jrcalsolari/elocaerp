<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_documents', function (Blueprint $table) {
            $table->string('record_origin', 40)->nullable()->after('status')->comment(
                'Origem histórica do documento. activation_import marca fiscal nascido no Ativador. Não controla automação.'
            );
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->string('record_origin', 40)->nullable()->after('status')->comment(
                'Origem histórica do cadastro. activation_import marca parceiro nascido no Ativador. Não controla automação.'
            );
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('record_origin', 40)->nullable()->after('status')->comment(
                'Origem histórica do cadastro. activation_import marca produto nascido no Ativador. Não controla automação.'
            );
        });
    }

    public function down(): void
    {
        Schema::table('fiscal_documents', function (Blueprint $table) {
            $table->dropColumn('record_origin');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('record_origin');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('record_origin');
        });
    }
};
