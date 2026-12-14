<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Decisão de 2026-12-14 (W2-PDV): a emissão de NFC-e no PDV é configurada por filial. Todos os caixas da filial
 * seguem a filial e compartilham a mesma série/sequência de NFC-e. A chave global `pdv.emit_nfce_mode`
 * deixa de existir: com ela ligada, todas as filiais herdam a emissão ligada.
 */
return new class extends Migration
{
    private const LEGACY_SETTING_KEY = 'pdv.emit_nfce_mode';

    public function up(): void
    {
        if (! Schema::hasTable('branches') || Schema::hasColumn('branches', 'nfce_emission_enabled')) {
            return;
        }

        Schema::table('branches', function (Blueprint $table) {
            $table->boolean('nfce_emission_enabled')
                ->default(false)
                ->after('csc_id')
                ->comment('Emite NFC-e nas vendas do PDV desta filial (todos os caixas da filial; venda fica em aberto até a NFC-e autorizar). Falso: o PDV finaliza a venda sem NFC-e');
        });

        if (! Schema::hasTable('tenant_settings')) {
            return;
        }

        $legacy = DB::table('tenant_settings')->where('key', self::LEGACY_SETTING_KEY)->value('value');

        if ($this->legacyEnabled($legacy)) {
            DB::table('branches')->update(['nfce_emission_enabled' => true]);
        }

        DB::table('tenant_settings')->where('key', self::LEGACY_SETTING_KEY)->delete();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('branches', 'nfce_emission_enabled')) {
            return;
        }

        if (Schema::hasTable('tenant_settings')) {
            $anyEnabled = DB::table('branches')->where('nfce_emission_enabled', true)->exists();

            DB::table('tenant_settings')->where('key', self::LEGACY_SETTING_KEY)->delete();
            DB::table('tenant_settings')->insert([
                'id' => (string) Str::uuid(),
                'key' => self::LEGACY_SETTING_KEY,
                'value' => json_encode($anyEnabled ? '1' : '0'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('nfce_emission_enabled');
        });
    }

    private function legacyEnabled(mixed $raw): bool
    {
        if ($raw === null) {
            return false;
        }

        $decoded = json_decode((string) $raw, true);
        $value = json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;

        return $value !== null && (string) $value !== '' && (string) $value !== '0';
    }
};
