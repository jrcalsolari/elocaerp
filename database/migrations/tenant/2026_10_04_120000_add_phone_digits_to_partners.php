<?php

use App\Models\Partner;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            if (! Schema::hasColumn('partners', 'phone_digits')) {
                $table->string('phone_digits', 15)->nullable()->after('phone')
                    ->comment('Telefone principal só dígitos — busca sem máscara');
            }
            if (! Schema::hasColumn('partners', 'whatsapp_digits')) {
                $table->string('whatsapp_digits', 15)->nullable()->after('whatsapp')
                    ->comment('WhatsApp só dígitos — busca sem máscara');
            }
        });

        Partner::query()
            ->where(function ($query) {
                $query->whereNotNull('phone')->orWhereNotNull('whatsapp');
            })
            ->chunkById(200, function ($partners) {
                foreach ($partners as $partner) {
                    $phoneDigits = BrazilianInputNormalizer::digitsOnly($partner->phone);
                    $whatsappDigits = BrazilianInputNormalizer::digitsOnly($partner->whatsapp);

                    $partner->forceFill([
                        'phone_digits' => filled($phoneDigits) ? $phoneDigits : null,
                        'whatsapp_digits' => filled($whatsappDigits) ? $whatsappDigits : null,
                    ])->saveQuietly();
                }
            });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            if (Schema::hasColumn('partners', 'phone_digits')) {
                $table->dropColumn('phone_digits');
            }
            if (Schema::hasColumn('partners', 'whatsapp_digits')) {
                $table->dropColumn('whatsapp_digits');
            }
        });
    }
};
