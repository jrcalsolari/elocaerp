<?php

use App\Enums\AiUsageOperation;
use App\Enums\AiUsageSource;
use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->table('ai_usage_events', function (Blueprint $table) {
            $table->unsignedBigInteger('input_tokens')->default(0)
                ->comment('Tokens de entrada sem cache (cobrados pela tarifa cheia de entrada).')->change();
            $table->unsignedBigInteger('cached_input_tokens')->default(0)
                ->comment('Tokens de entrada lidos do cache do provedor (tarifa reduzida).')->change();
            $table->unsignedBigInteger('output_tokens')->default(0)
                ->comment('Tokens de saída (inclui os tokens de raciocínio).')->change();

            $table->string('invocation_id', 64)->nullable()->after('id')
                ->comment('ID da invocação no SDK de IA; liga início, fim e subchamadas.');
            $table->string('parent_invocation_id', 64)->nullable()->after('invocation_id')
                ->comment('Invocação pai quando a chamada é de um subagente (ex.: Construtor → explorador).');
            $table->string('source', 32)->nullable()->after('conversation_id')
                ->comment(ColumnCommentBuilder::forEnum('Funcionalidade que originou o uso de IA', AiUsageSource::class));
            $table->string('operation', 32)->default(AiUsageOperation::Text->value)->after('source')
                ->comment(ColumnCommentBuilder::forEnum('Tipo de chamada ao provedor', AiUsageOperation::class));
            $table->string('route_name', 191)->nullable()->after('operation')
                ->comment('Rota Laravel ativa quando a IA foi chamada (tela/ação de origem).');
            $table->string('screen_key', 128)->nullable()->after('route_name')
                ->comment('Chave da tela/agente de origem (ex.: rota da listagem do copiloto).');
            $table->json('context')->nullable()->after('screen_key')
                ->comment('Detalhes da origem: conversa, automação, página do Construtor, método HTTP etc.');
            $table->string('requested_model', 128)->nullable()->after('model')
                ->comment('Modelo pedido pelo sistema; model guarda o que o provedor de fato usou.');
            $table->unsignedBigInteger('cache_write_input_tokens')->default(0)->after('cached_input_tokens')
                ->comment('Tokens de entrada gravados no cache do provedor (tarifa de escrita em cache).');
            $table->unsignedBigInteger('reasoning_tokens')->default(0)->after('output_tokens')
                ->comment('Tokens de raciocínio (já contidos em output_tokens; informativo).');
            $table->unsignedBigInteger('total_tokens')->default(0)->after('reasoning_tokens')
                ->comment('Entrada sem cache + cache lido + cache gravado + saída.');
            $table->decimal('billable_units', 18, 4)->nullable()->after('total_tokens')
                ->comment('Unidades cobradas fora de tokens (caracteres de voz, segundos de áudio, imagens).');
            $table->string('unit_type', 32)->nullable()->after('billable_units')
                ->comment('Unidade de billable_units: characters, seconds, images, searches.');
            $table->decimal('cost_usd', 18, 8)->nullable()->after('unit_type')
                ->comment('Custo exato da chamada em dólar pela tabela de preços vigente; nulo = modelo sem preço.');
            $table->decimal('usd_brl_rate', 12, 6)->nullable()->after('cost_usd')
                ->comment('Cotação USD→BRL (PTAX venda) aplicada no momento da chamada.');
            $table->decimal('cost_brl', 18, 6)->nullable()->after('usd_brl_rate')
                ->comment('Custo em reais = cost_usd × usd_brl_rate.');
            $table->boolean('pricing_missing')->default(false)->after('cost_brl')
                ->comment('Verdadeiro quando não havia preço cadastrado para o modelo.');
            $table->boolean('rate_fallback')->default(false)->after('pricing_missing')
                ->comment('Verdadeiro quando a cotação usada foi a de reserva da configuração (sem PTAX).');
            $table->uuid('pricing_id')->nullable()->after('rate_fallback')
                ->comment('Preço (ai_model_pricings) aplicado ao cálculo.');
            $table->string('error_class', 191)->nullable()->after('status')
                ->comment('Classe da exceção quando a chamada falhou.');
            $table->text('error_message')->nullable()->after('error_class')
                ->comment('Mensagem do erro quando a chamada falhou.');

            $table->index('invocation_id');
            $table->index('parent_invocation_id');
            $table->index(['source', 'created_at']);
            $table->index(['model', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('ai_usage_events', function (Blueprint $table) {
            $table->dropIndex(['invocation_id']);
            $table->dropIndex(['parent_invocation_id']);
            $table->dropIndex(['source', 'created_at']);
            $table->dropIndex(['model', 'created_at']);
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropIndex(['created_at']);
            $table->dropColumn([
                'invocation_id', 'parent_invocation_id', 'source', 'operation', 'route_name', 'screen_key', 'context',
                'requested_model', 'cache_write_input_tokens', 'reasoning_tokens', 'total_tokens', 'billable_units',
                'unit_type', 'cost_usd', 'usd_brl_rate', 'cost_brl', 'pricing_missing', 'rate_fallback', 'pricing_id',
                'error_class', 'error_message',
            ]);
        });
    }
};
