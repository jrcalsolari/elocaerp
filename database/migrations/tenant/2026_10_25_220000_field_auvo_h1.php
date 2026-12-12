<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            if (! Schema::hasColumn('field_visits', 'traveled_km')) {
                $table->decimal('traveled_km', 10, 2)->nullable()
                    ->comment('Quilometragem estimada da execução (GPS ou informada)');
            }
        });

        Schema::table('field_technicians', function (Blueprint $table) {
            if (! Schema::hasColumn('field_technicians', 'base_latitude')) {
                $table->decimal('base_latitude', 10, 7)->nullable()->comment('Ponto base: latitude de partida');
            }
            if (! Schema::hasColumn('field_technicians', 'base_longitude')) {
                $table->decimal('base_longitude', 10, 7)->nullable()->comment('Ponto base: longitude de partida');
            }
            if (! Schema::hasColumn('field_technicians', 'base_location_label')) {
                $table->string('base_location_label', 255)->nullable()->comment('Rótulo do ponto base (casa, filial)');
            }
        });
    }

    public function down(): void
    {
        Schema::table('field_visits', function (Blueprint $table) {
            if (Schema::hasColumn('field_visits', 'traveled_km')) {
                $table->dropColumn('traveled_km');
            }
        });

        Schema::table('field_technicians', function (Blueprint $table) {
            foreach (['base_latitude', 'base_longitude', 'base_location_label'] as $col) {
                if (Schema::hasColumn('field_technicians', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
