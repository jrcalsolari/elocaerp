<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('field_stock_request_items');
        Schema::dropIfExists('field_stock_requests');
    }

    public function down(): void
    {
        // Removido de produto: material de campo via compras/cotações do ERP.
    }
};
