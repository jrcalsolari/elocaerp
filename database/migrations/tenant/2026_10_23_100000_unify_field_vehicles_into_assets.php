<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            if (! Schema::hasColumn('assets', 'is_company_owned')) {
                $table->boolean('is_company_owned')->default(false)->after('notes')
                    ->comment('Patrimônio da empresa — excluído de locação ao cliente, elegível para O.S. e Field');
            }
            if (! Schema::hasColumn('assets', 'field_fleet_enabled')) {
                $table->boolean('field_fleet_enabled')->default(false)->after('is_company_owned')
                    ->comment('Participa de checkout de frota Field (técnico)');
            }
        });

        Schema::table('field_vehicle_checkouts', function (Blueprint $table) {
            if (! Schema::hasColumn('field_vehicle_checkouts', 'asset_id')) {
                $table->foreignUuid('asset_id')->nullable()->after('id')
                    ->comment('Equipamento patrimônio (substitui veículo operacional legado)')
                    ->constrained('assets')->nullOnDelete();
            }
        });

        if (Schema::hasTable('field_operational_vehicles')) {
            $vehicles = DB::table('field_operational_vehicles')->whereNull('archived_at')->get();
            foreach ($vehicles as $vehicle) {
                $productId = DB::table('products')->where('is_service', false)->value('id');
                if ($productId === null) {
                    continue;
                }

                $assetId = (string) Str::uuid();
                DB::table('assets')->insert([
                    'id' => $assetId,
                    'uuid' => (string) Str::uuid(),
                    'product_id' => $productId,
                    'asset_tag' => $vehicle->qr_code ?: ('FLEET-'.$vehicle->plate),
                    'status' => 'available',
                    'is_company_owned' => true,
                    'field_fleet_enabled' => true,
                    'type_attributes' => json_encode([
                        'license_plate' => $vehicle->plate,
                        'fleet_name' => $vehicle->name,
                        'odometer_km' => $vehicle->odometer_km,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('field_vehicle_checkouts')
                    ->where('field_operational_vehicle_id', $vehicle->id)
                    ->update(['asset_id' => $assetId]);
            }
        }

        if (Schema::hasColumn('field_vehicle_checkouts', 'field_operational_vehicle_id')) {
            Schema::table('field_vehicle_checkouts', function (Blueprint $table) {
                $table->dropForeign(['field_operational_vehicle_id']);
                $table->dropColumn('field_operational_vehicle_id');
            });
        }

        Schema::dropIfExists('field_operational_vehicles');
    }

    public function down(): void
    {
        Schema::create('field_operational_vehicles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('plate', 10)->unique()->comment('Placa do veículo operacional');
            $table->string('name')->nullable()->comment('Apelido ou descrição do veículo');
            $table->string('qr_code')->nullable()->unique()->comment('Código QR para checkout rápido');
            $table->unsignedInteger('odometer_km')->default(0)->comment('Quilometragem atual do odômetro');
            $table->timestamp('archived_at')->nullable()->comment('Arquivado — não excluir');
            $table->timestamps();
        });

        Schema::table('field_vehicle_checkouts', function (Blueprint $table) {
            $table->foreignUuid('field_operational_vehicle_id')->nullable()
                ->constrained('field_operational_vehicles')->cascadeOnDelete();
            if (Schema::hasColumn('field_vehicle_checkouts', 'asset_id')) {
                $table->dropConstrainedForeignId('asset_id');
            }
        });

        Schema::table('assets', function (Blueprint $table) {
            if (Schema::hasColumn('assets', 'field_fleet_enabled')) {
                $table->dropColumn('field_fleet_enabled');
            }
            if (Schema::hasColumn('assets', 'is_company_owned')) {
                $table->dropColumn('is_company_owned');
            }
        });
    }
};
