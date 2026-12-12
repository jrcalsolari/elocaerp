<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('fiscal_ind_op', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedTinyInteger('code')->unique();
            $table->string('description');
            $table->string('operation_pattern', 30)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('fiscal_ind_op');
    }
};
