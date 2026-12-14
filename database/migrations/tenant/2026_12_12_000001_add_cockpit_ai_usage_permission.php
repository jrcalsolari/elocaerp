<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissão para ver o consumo de IA (tokens e valores) na aba "Uso de IA" do Cockpit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Permission::findOrCreate('cockpit.ai_usage', 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'cockpit.ai_usage')->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
