<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('whatsapp_country_code', 5)->default('55')->after('whatsapp')
                ->comment('Código DDI do WhatsApp. Formato: numérico sem + (padrão 55 Brasil)');
        });

        Schema::table('partner_contacts', function (Blueprint $table) {
            $table->string('whatsapp_country_code', 5)->default('55')->after('whatsapp')
                ->comment('Código DDI do WhatsApp do contato. Formato: numérico sem + (padrão 55 Brasil)');
        });
    }

    public function down(): void
    {
        Schema::table('partner_contacts', function (Blueprint $table) {
            $table->dropColumn('whatsapp_country_code');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('whatsapp_country_code');
        });
    }
};
