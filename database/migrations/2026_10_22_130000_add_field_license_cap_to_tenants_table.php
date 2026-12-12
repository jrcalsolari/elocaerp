<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table) {
            $table->unsignedInteger('field_max_technician_licenses')
                ->nullable()
                ->after('security_mfa_methods')
                ->comment('Teto master de licenças Field Service (billing plataforma)');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table) {
            $table->dropColumn('field_max_technician_licenses');
        });
    }
};
