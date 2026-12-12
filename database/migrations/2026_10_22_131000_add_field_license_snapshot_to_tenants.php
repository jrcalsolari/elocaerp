<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table) {
            $table->unsignedInteger('field_license_active_snapshot')
                ->nullable()
                ->after('field_max_technician_licenses')
                ->comment('Última contagem de licenças Field ativas (billing)');
            $table->timestamp('field_license_snapshot_at')
                ->nullable()
                ->after('field_license_active_snapshot');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table) {
            $table->dropColumn(['field_license_active_snapshot', 'field_license_snapshot_at']);
        });
    }
};
