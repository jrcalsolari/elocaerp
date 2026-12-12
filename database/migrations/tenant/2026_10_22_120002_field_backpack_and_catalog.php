<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            if (! Schema::hasColumn('warehouses', 'is_field_backpack')) {
                $table->boolean('is_field_backpack')->default(false)->after('active')
                    ->comment('Depósito mochila vinculado a colaborador de campo');
            }
            if (! Schema::hasColumn('warehouses', 'field_technician_id')) {
                $table->foreignUuid('field_technician_id')->nullable()->after('is_field_backpack')
                    ->comment('Colaborador dono da mochila')
                    ->constrained('field_technicians')->nullOnDelete();
            }
        });

        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'field_catalog')) {
                $table->boolean('field_catalog')->default(false)->after('is_service')
                    ->comment('Item disponível no catálogo de consumo Field');
            }
        });
    }

    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            if (Schema::hasColumn('warehouses', 'field_technician_id')) {
                $table->dropConstrainedForeignId('field_technician_id');
            }
            if (Schema::hasColumn('warehouses', 'is_field_backpack')) {
                $table->dropColumn('is_field_backpack');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'field_catalog')) {
                $table->dropColumn('field_catalog');
            }
        });
    }
};
