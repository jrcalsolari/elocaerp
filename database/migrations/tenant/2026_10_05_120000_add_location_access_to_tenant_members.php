<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_members', function (Blueprint $table) {
            $table->string('location_access', 16)->default('all')->after('is_active')
                ->comment('Abrangência de filiais/depósitos do membro. Enum: all=todas; restricted=limitado às vinculadas em tenant_member_branches/tenant_member_warehouses');
        });

        DB::table('tenant_members')->update(['location_access' => 'all']);

        Schema::create('tenant_member_branches', function (Blueprint $table) {
            $table->foreignUuid('tenant_member_id')->comment('Membro do tenant. FK: tenant_members.id')->constrained('tenant_members')->cascadeOnDelete();
            $table->foreignUuid('branch_id')->comment('Filial liberada para o membro. FK: branches.id')->constrained('branches')->cascadeOnDelete();
            $table->primary(['tenant_member_id', 'branch_id']);
        });

        Schema::create('tenant_member_warehouses', function (Blueprint $table) {
            $table->foreignUuid('tenant_member_id')->comment('Membro do tenant. FK: tenant_members.id')->constrained('tenant_members')->cascadeOnDelete();
            $table->foreignUuid('warehouse_id')->comment('Depósito liberado para o membro. FK: warehouses.id')->constrained('warehouses')->cascadeOnDelete();
            $table->primary(['tenant_member_id', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_member_warehouses');
        Schema::dropIfExists('tenant_member_branches');

        Schema::table('tenant_members', function (Blueprint $table) {
            $table->dropColumn('location_access');
        });
    }
};
