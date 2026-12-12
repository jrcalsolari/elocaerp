<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activation_proposals', function (Blueprint $table) {
            $table->index(
                ['activation_project_id', 'status', 'kind'],
                'activation_proposals_project_status_kind_index',
            );
        });

        Schema::table('activation_projects', function (Blueprint $table) {
            $table->index(['created_at'], 'activation_projects_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('activation_proposals', function (Blueprint $table) {
            $table->dropIndex('activation_proposals_project_status_kind_index');
        });

        Schema::table('activation_projects', function (Blueprint $table) {
            $table->dropIndex('activation_projects_created_at_index');
        });
    }
};
