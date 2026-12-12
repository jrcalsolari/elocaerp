<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('ai_usage_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tenant_id')->nullable();
            $table->uuid('user_id')->nullable();
            $table->uuid('conversation_id')->nullable();
            $table->string('role', 32);
            $table->string('agent', 128);
            $table->string('provider', 64);
            $table->string('model', 128);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('cached_input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedSmallInteger('steps')->default(0);
            $table->string('status', 32);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['agent', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('ai_usage_events');
    }
};
