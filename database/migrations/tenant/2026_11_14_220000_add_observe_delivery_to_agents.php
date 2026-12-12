<?php

use App\Models\Agent;
use App\Support\Automation\AgentObserveDelivery;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->json('observe_delivery')->nullable()->after('autonomy')->comment(
                'Entrega do resumo em modo Só apontar: enabled, audience (owner|team|commercial|fiscal), channels (in_app, email).'
            );
        });

        Agent::query()
            ->where('catalog_key', 'resumo-manha')
            ->whereNull('observe_delivery')
            ->update([
                'observe_delivery' => AgentObserveDelivery::catalogDefault(),
            ]);
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn('observe_delivery');
        });
    }
};
