<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_visit_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('field_visit_id')->comment('Visita da foto/anexo')->constrained('field_visits')->cascadeOnDelete();
            $table->string('caption')->nullable()->comment('Legenda opcional');
            $table->string('mime', 80)->default('image/jpeg')->comment('Tipo MIME da imagem');
            $table->longText('image_data')->comment('Imagem (data URL base64) enviada pelo app');
            $table->foreignUuid('field_technician_id')->nullable()->comment('Colaborador que enviou')->constrained('field_technicians')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_visit_attachments');
    }
};
