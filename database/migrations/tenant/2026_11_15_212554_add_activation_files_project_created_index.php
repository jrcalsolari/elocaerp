<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activation_files', function (Blueprint $table) {
            $table->index(
                ['activation_project_id', 'created_at'],
                'activation_files_project_created_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('activation_files', function (Blueprint $table) {
            $table->dropIndex('activation_files_project_created_index');
        });
    }
};
