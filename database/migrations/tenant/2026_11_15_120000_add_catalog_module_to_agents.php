<?php

use App\Automation\Catalog\DefaultAgentsCatalog;
use App\Models\Agent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('catalog_module', 32)->nullable()->after('catalog_key')->comment(
                'Módulo de agrupamento na central para cargos do catálogo (comercial, operacao, financeiro, etc.).'
            );
        });

        Agent::query()->whereNotNull('catalog_key')->each(function (Agent $agent): void {
            $module = DefaultAgentsCatalog::moduleKey((string) $agent->catalog_key);
            if ($module !== null) {
                $agent->update(['catalog_module' => $module]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn('catalog_module');
        });
    }
};
