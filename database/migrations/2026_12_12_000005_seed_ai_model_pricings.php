<?php

use Database\Seeders\AiModelPricingSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Carrega a tabela de preços oficial em todos os ambientes (produção não roda seeders).
 */
return new class extends Migration
{
    public function up(): void
    {
        (new AiModelPricingSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
