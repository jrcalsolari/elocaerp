<?php

use App\Enums\CommercialItemIntent;
use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_document_items', function (Blueprint $table) {
            $table->string('commercial_intent', 20)
                ->default(CommercialItemIntent::Sale->value)
                ->after('description')
                ->comment(ColumnCommentBuilder::forEnum(
                    'Destino comercial do item no orçamento: venda, locação ou serviço',
                    CommercialItemIntent::class,
                ));
        });

        $rows = DB::table('commercial_document_items as items')
            ->join('products as products', 'products.id', '=', 'items.product_id')
            ->select('items.id', 'products.is_service', 'products.rental_enabled', 'products.sale_enabled')
            ->get();

        foreach ($rows as $row) {
            $intent = CommercialItemIntent::Sale->value;

            if ($row->is_service) {
                $intent = CommercialItemIntent::Service->value;
            } elseif ($row->rental_enabled && ! $row->sale_enabled) {
                $intent = CommercialItemIntent::Rental->value;
            }

            DB::table('commercial_document_items')->where('id', $row->id)->update([
                'commercial_intent' => $intent,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('commercial_document_items', function (Blueprint $table) {
            $table->dropColumn('commercial_intent');
        });
    }
};
