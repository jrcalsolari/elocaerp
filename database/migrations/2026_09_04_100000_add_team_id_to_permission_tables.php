<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $teamForeignKey = $columnNames['team_foreign_key'] ?? 'team_id';

        Schema::table($tableNames['roles'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (! Schema::hasColumn($tableNames['roles'], $teamForeignKey)) {
                $table->dropUnique(['name', 'guard_name']);
                $table->uuid($teamForeignKey)->nullable()->after('id');
                $table->index($teamForeignKey, 'roles_team_foreign_key_index');
                $table->unique([$teamForeignKey, 'name', 'guard_name']);
            }
        });

        Schema::table($tableNames['model_has_roles'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (! Schema::hasColumn($tableNames['model_has_roles'], $teamForeignKey)) {
                $table->uuid($teamForeignKey)->nullable()->after('role_id');
                $table->index($teamForeignKey, 'model_has_roles_team_foreign_key_index');
            }
        });

        Schema::table($tableNames['model_has_permissions'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (! Schema::hasColumn($tableNames['model_has_permissions'], $teamForeignKey)) {
                $table->uuid($teamForeignKey)->nullable()->after('permission_id');
                $table->index($teamForeignKey, 'model_has_permissions_team_foreign_key_index');
            }
        });
    }

    public function down(): void
    {
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $teamForeignKey = $columnNames['team_foreign_key'] ?? 'team_id';

        Schema::table($tableNames['model_has_permissions'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (Schema::hasColumn($tableNames['model_has_permissions'], $teamForeignKey)) {
                $table->dropIndex('model_has_permissions_team_foreign_key_index');
                $table->dropColumn($teamForeignKey);
            }
        });

        Schema::table($tableNames['model_has_roles'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (Schema::hasColumn($tableNames['model_has_roles'], $teamForeignKey)) {
                $table->dropIndex('model_has_roles_team_foreign_key_index');
                $table->dropColumn($teamForeignKey);
            }
        });

        Schema::table($tableNames['roles'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (Schema::hasColumn($tableNames['roles'], $teamForeignKey)) {
                $table->dropUnique([$teamForeignKey, 'name', 'guard_name']);
                $table->dropIndex('roles_team_foreign_key_index');
                $table->dropColumn($teamForeignKey);
                $table->unique(['name', 'guard_name']);
            }
        });
    }
};
