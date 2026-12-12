<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            if (! Schema::hasColumn('assets', 'warranty_months')) {
                $table->unsignedSmallInteger('warranty_months')->nullable()->after('in_service_at')
                    ->comment('Prazo de garantia em meses, a partir da compra.');
            }

            if (! Schema::hasColumn('assets', 'warranty_until')) {
                $table->date('warranty_until')->nullable()->after('warranty_months')
                    ->comment('Data final da garantia do equipamento.');
            }

            if (! Schema::hasColumn('assets', 'indemnity_value')) {
                $table->decimal('indemnity_value', 15, 2)->nullable()->after('warranty_until')
                    ->comment('Valor de indenização do bem em caso de perda.');
            }

            if (! Schema::hasColumn('assets', 'condition')) {
                $table->string('condition', 20)->nullable()->after('indemnity_value')
                    ->comment('Estado de conservação do bem. Enum: excellent=Ótimo; good=Bom; fair=Regular; poor=Ruim. Ref: App\Enums\AssetCondition');
            }

            if (! Schema::hasColumn('assets', 'location_notes')) {
                $table->string('location_notes', 255)->nullable()->after('branch_id')
                    ->comment('Local físico do bem, como pátio ou prateleira.');
            }

            if (! Schema::hasColumn('assets', 'responsible_user_id')) {
                $table->uuid('responsible_user_id')->nullable()->after('location_notes')
                    ->comment('Usuário responsável pelo bem. FK lógica: users.id');
            }

            if (! Schema::hasColumn('assets', 'notes')) {
                $table->text('notes')->nullable()->after('responsible_user_id')
                    ->comment('Observações gerais do equipamento.');
            }

            if (! Schema::hasColumn('assets', 'sold_at')) {
                $table->timestamp('sold_at')->nullable()->after('notes')
                    ->comment('Momento em que o bem foi vendido.');
            }

            if (! Schema::hasColumn('assets', 'type_attributes')) {
                $table->json('type_attributes')->nullable()->after('custom_fields')
                    ->comment('Atributos nativos do tipo de bem, como tensão, placa ou IMEI.');
            }
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $columns = [
                'warranty_months',
                'warranty_until',
                'indemnity_value',
                'condition',
                'location_notes',
                'responsible_user_id',
                'notes',
                'sold_at',
                'type_attributes',
            ];

            $present = array_values(array_filter(
                $columns,
                fn (string $column) => Schema::hasColumn('assets', $column),
            ));

            if ($present !== []) {
                $table->dropColumn($present);
            }
        });
    }
};
