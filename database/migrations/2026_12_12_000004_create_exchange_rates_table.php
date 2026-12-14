<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('exchange_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('currency_pair', 7)->comment('Par de moedas, ex.: USD_BRL.');
            $table->decimal('rate', 12, 6)->comment('Cotação de venda do par na data.');
            $table->date('rate_date')->comment('Data de referência da cotação.');
            $table->string('source', 32)->comment('Origem da cotação (bcb_ptax, manual).');
            $table->timestamps();

            $table->unique(['currency_pair', 'rate_date']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('exchange_rates');
    }
};
