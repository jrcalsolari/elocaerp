<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('fiscal_nbs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 9)->unique();
            $table->string('description');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('fiscal_nbs');
    }
};
