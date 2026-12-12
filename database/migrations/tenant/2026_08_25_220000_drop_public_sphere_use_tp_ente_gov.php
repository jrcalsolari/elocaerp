<?php

use App\Support\Fiscal\TpEnteGov;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('partners', 'public_sphere')) {
            $map = [
                'uniao' => TpEnteGov::UNIAO,
                'estado' => TpEnteGov::ESTADO,
                'df' => TpEnteGov::DISTRITO_FEDERAL,
                'municipio' => TpEnteGov::MUNICIPIO,
            ];

            foreach ($map as $sphere => $tpEnte) {
                DB::table('partners')
                    ->whereNull('tp_ente_gov')
                    ->where('public_sphere', $sphere)
                    ->update(['tp_ente_gov' => $tpEnte]);
            }

            Schema::table('partners', function (Blueprint $table) {
                $table->dropColumn('public_sphere');
            });
        }

        if (Schema::hasColumn('fiscal_legal_natures', 'public_sphere')) {
            $map = [
                'uniao' => TpEnteGov::UNIAO,
                'estado' => TpEnteGov::ESTADO,
                'df' => TpEnteGov::DISTRITO_FEDERAL,
                'municipio' => TpEnteGov::MUNICIPIO,
            ];

            foreach ($map as $sphere => $tpEnte) {
                DB::table('fiscal_legal_natures')
                    ->whereNull('tp_ente_gov')
                    ->where('public_sphere', $sphere)
                    ->update(['tp_ente_gov' => $tpEnte]);
            }

            Schema::table('fiscal_legal_natures', function (Blueprint $table) {
                $table->dropColumn('public_sphere');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('partners', 'public_sphere')) {
            Schema::table('partners', function (Blueprint $table) {
                $table->string('public_sphere', 20)->default('nenhum')->after('legal_nature_label');
            });

            foreach ([
                TpEnteGov::UNIAO => 'uniao',
                TpEnteGov::ESTADO => 'estado',
                TpEnteGov::DISTRITO_FEDERAL => 'df',
                TpEnteGov::MUNICIPIO => 'municipio',
            ] as $tpEnte => $sphere) {
                DB::table('partners')
                    ->where('tp_ente_gov', $tpEnte)
                    ->update(['public_sphere' => $sphere]);
            }
        }

        if (! Schema::hasColumn('fiscal_legal_natures', 'public_sphere')) {
            Schema::table('fiscal_legal_natures', function (Blueprint $table) {
                $table->string('public_sphere', 20)->nullable()->after('is_public_company');
            });

            foreach ([
                TpEnteGov::UNIAO => 'uniao',
                TpEnteGov::ESTADO => 'estado',
                TpEnteGov::DISTRITO_FEDERAL => 'df',
                TpEnteGov::MUNICIPIO => 'municipio',
            ] as $tpEnte => $sphere) {
                DB::table('fiscal_legal_natures')
                    ->where('tp_ente_gov', $tpEnte)
                    ->update(['public_sphere' => $sphere]);
            }
        }
    }
};
