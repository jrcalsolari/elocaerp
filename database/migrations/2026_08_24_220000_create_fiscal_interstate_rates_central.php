<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('fiscal_interstate_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('origin_state', 2);
            $table->string('dest_state', 2);
            $table->decimal('rate_percent', 8, 4);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['origin_state', 'dest_state']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('fiscal_interstate_rates');
    }
};
