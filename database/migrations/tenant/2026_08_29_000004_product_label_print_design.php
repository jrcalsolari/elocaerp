<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_labels', function (Blueprint $table) {
            $table->boolean('is_default')->default(false)->after('active')
                ->comment('Indica se este é o modelo padrão de impressão do tenant');
            $table->string('paper_preset', 32)->default('a4_2x5')->after('is_default')
                ->comment('Preset de papel. Enum: pimaco_6182; pimaco_6180; a4_2x5; a4_2x7; thermal_50x30; thermal_80x40; thermal_100x50; custom');
            $table->decimal('page_width_mm', 8, 2)->default(210)->after('paper_preset')
                ->comment('Largura da folha em milímetros');
            $table->decimal('page_height_mm', 8, 2)->default(297)->after('page_width_mm')
                ->comment('Altura da folha em milímetros');
            $table->string('orientation', 16)->default('portrait')->after('page_height_mm')
                ->comment('Orientação da folha. Enum: portrait; landscape');
            $table->decimal('label_width_mm', 8, 2)->default(99.1)->after('orientation')
                ->comment('Largura de uma etiqueta em milímetros');
            $table->decimal('label_height_mm', 8, 2)->default(25.4)->after('label_width_mm')
                ->comment('Altura de uma etiqueta em milímetros');
            $table->unsignedTinyInteger('columns')->default(2)->after('label_height_mm')
                ->comment('Número de colunas de etiquetas por folha');
            $table->unsignedTinyInteger('rows')->default(5)->after('columns')
                ->comment('Número de linhas de etiquetas por folha');
            $table->decimal('gap_x_mm', 8, 2)->default(2.5)->after('rows')
                ->comment('Espaço horizontal entre etiquetas em milímetros');
            $table->decimal('gap_y_mm', 8, 2)->default(0)->after('gap_x_mm')
                ->comment('Espaço vertical entre etiquetas em milímetros');
            $table->decimal('margin_top_mm', 8, 2)->default(12.7)->after('gap_y_mm')
                ->comment('Margem superior da folha em milímetros');
            $table->decimal('margin_right_mm', 8, 2)->default(4.6)->after('margin_top_mm')
                ->comment('Margem direita da folha em milímetros');
            $table->decimal('margin_bottom_mm', 8, 2)->default(12.7)->after('margin_right_mm')
                ->comment('Margem inferior da folha em milímetros');
            $table->decimal('margin_left_mm', 8, 2)->default(4.6)->after('margin_bottom_mm')
                ->comment('Margem esquerda da folha em milímetros');
            $table->json('design')->nullable()->after('margin_left_mm')
                ->comment('Layout visual da etiqueta (elementos posicionados em mm). Formato: JSON v1');
        });

        Schema::table('product_labels', function (Blueprint $table) {
            $table->comment('Modelos de impressão de etiquetas de produto');
        });
    }

    public function down(): void
    {
        Schema::table('product_labels', function (Blueprint $table) {
            $table->dropColumn([
                'is_default',
                'paper_preset',
                'page_width_mm',
                'page_height_mm',
                'orientation',
                'label_width_mm',
                'label_height_mm',
                'columns',
                'rows',
                'gap_x_mm',
                'gap_y_mm',
                'margin_top_mm',
                'margin_right_mm',
                'margin_bottom_mm',
                'margin_left_mm',
                'design',
            ]);
            $table->comment('Catálogo de etiquetas/tags para agrupamento de produtos');
        });
    }
};
