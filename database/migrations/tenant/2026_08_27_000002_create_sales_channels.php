<?php

use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_channels', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do canal de venda (ex.: Loja, WhatsApp, Site)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('o canal de venda'));
            $table->timestamps();

            $table->unique('name', 'sales_channels_name_unique');
            $table->comment('Catálogo de canais de venda usados em documentos comerciais');
        });

        $now = now();

        foreach (['Loja / balcão', 'WhatsApp', 'Telefone', 'Site', 'Marketplace', 'Indicação', 'Representante'] as $name) {
            DB::table('sales_channels')->insert([
                'id' => (string) Str::uuid(),
                'name' => $name,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->foreignUuid('sales_channel_id')->nullable()->after('price_table_id')
                ->comment(ColumnCommentBuilder::make('Canal de venda do documento')
                    ->fk('sales_channels')
                    ->build())
                ->constrained('sales_channels')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commercial_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_channel_id');
        });

        Schema::dropIfExists('sales_channels');
    }
};
