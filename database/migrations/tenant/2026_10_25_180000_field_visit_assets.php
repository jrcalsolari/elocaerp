<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_visit_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_visit_id')->comment('Visita em que o ativo foi instalado/vinculado')->constrained('field_visits')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->comment('Ativo do cliente ou patrimônio')->constrained('assets')->cascadeOnDelete();
            $table->timestamp('installed_at')->nullable()->comment('Momento da instalação no local');
            $table->timestamps();
            $table->unique(['field_visit_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_visit_assets');
    }
};
