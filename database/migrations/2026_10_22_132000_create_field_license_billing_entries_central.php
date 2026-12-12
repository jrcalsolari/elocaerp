<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('field_license_billing_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tenant_id')->comment('FK lógica: tenants.id');
            $table->date('billing_month')->comment('Primeiro dia do mês de referência');
            $table->unsignedInteger('active_licenses')->comment('Licenças ativas no snapshot');
            $table->unsignedInteger('license_cap')->nullable()->comment('Teto contratado no master');
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('status', 20)->default('pending')->comment('pending, invoiced, waived');
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'billing_month']);
            $table->index(['billing_month', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('field_license_billing_entries');
    }
};
