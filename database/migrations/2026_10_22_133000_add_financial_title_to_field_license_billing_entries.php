<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('field_license_billing_entries', function (Blueprint $table) {
            $table->uuid('tenant_financial_title_uuid')
                ->nullable()
                ->after('status')
                ->comment('UUID do título a receber gerado no banco do tenant');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('field_license_billing_entries', function (Blueprint $table) {
            $table->dropColumn('tenant_financial_title_uuid');
        });
    }
};
