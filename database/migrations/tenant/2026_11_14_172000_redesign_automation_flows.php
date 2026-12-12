<?php

use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (Schema::hasTable('agent_automations') && Schema::hasColumn('agent_automations', 'agent_id')) {
            Schema::table('agent_automations', function (Blueprint $table) {
                $table->dropForeign(['agent_id']);
            });

            if ($driver === 'mysql') {
                DB::statement('ALTER TABLE agent_automations MODIFY agent_id CHAR(36) NULL COMMENT \'Agente legado ou modelo do catálogo\'');
            } elseif ($driver === 'sqlite') {
                Schema::table('agent_automations', function (Blueprint $table) {
                    $table->dropColumn('agent_id');
                });
                Schema::table('agent_automations', function (Blueprint $table) {
                    $table->foreignUuid('agent_id')->nullable()->after('id')
                        ->comment(ColumnCommentBuilder::make('Agente legado ou modelo do catálogo')->fk('agents')->build())
                        ->constrained('agents')->nullOnDelete();
                });
            }

            if ($driver !== 'sqlite') {
                Schema::table('agent_automations', function (Blueprint $table) {
                    $table->foreign('agent_id')->references('id')->on('agents')->nullOnDelete();
                });
            }
        }

        if (Schema::hasTable('agent_runs') && Schema::hasColumn('agent_runs', 'agent_id')) {
            Schema::table('agent_runs', function (Blueprint $table) {
                $table->dropForeign(['agent_id']);
            });

            if ($driver === 'mysql') {
                DB::statement('ALTER TABLE agent_runs MODIFY agent_id CHAR(36) NULL COMMENT \'Agente executado em passo, se houver\'');
            } elseif ($driver === 'sqlite') {
                Schema::table('agent_runs', function (Blueprint $table) {
                    $table->dropColumn('agent_id');
                });
                Schema::table('agent_runs', function (Blueprint $table) {
                    $table->foreignUuid('agent_id')->nullable()->after('id')
                        ->comment(ColumnCommentBuilder::make('Agente executado em passo, se houver')->fk('agents')->build())
                        ->constrained('agents')->nullOnDelete();
                });
            }

            if ($driver !== 'sqlite') {
                Schema::table('agent_runs', function (Blueprint $table) {
                    $table->foreign('agent_id')->references('id')->on('agents')->nullOnDelete();
                });
            }
        }

        Schema::table('agent_runs', function (Blueprint $table) {
            if (Schema::hasColumn('agent_runs', 'parent_run_id')) {
                return;
            }
            $table->foreignUuid('parent_run_id')->nullable()->after('agent_automation_id')->comment(ColumnCommentBuilder::make('Run pai quando subfluxo assíncrono')->fk('agent_runs')->build());
            $table->foreignUuid('root_run_id')->nullable()->after('parent_run_id')->comment(ColumnCommentBuilder::make('Run raiz da cadeia de subfluxos')->fk('agent_runs')->build());
            $table->unsignedSmallInteger('invoke_depth')->default(0)->comment('Profundidade na cadeia de subfluxos');
            $table->string('invoked_by_node_id', 64)->nullable()->comment('Id do nó flow que disparou o subfluxo');
            $table->json('context')->nullable()->comment('Contexto do fluxo (API, capturas) resumido para diário');

            $table->foreign('parent_run_id')->references('id')->on('agent_runs')->nullOnDelete();
            $table->foreign('root_run_id')->references('id')->on('agent_runs')->nullOnDelete();
        });

        if (Schema::hasTable('automation_connection_actions') && ! Schema::hasColumn('automation_connection_actions', 'purpose')) {
            Schema::table('automation_connection_actions', function (Blueprint $table) {
                $table->string('purpose', 16)->default('mutate')->after('enabled')->comment('query para condição GET; mutate para ação');
                $table->json('response_hints')->nullable()->after('purpose')->comment('Paths de exemplo para o construtor de condição');
                $table->json('retry_policy')->nullable()->after('response_hints')->comment('Retries opcionais para a chamada HTTP');
            });
        }

        $this->migrateLegacyAgentNodes();
    }

    public function down(): void
    {
        Schema::table('automation_connection_actions', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'response_hints', 'retry_policy']);
        });

        Schema::table('agent_runs', function (Blueprint $table) {
            $table->dropForeign(['parent_run_id']);
            $table->dropForeign(['root_run_id']);
            $table->dropColumn(['parent_run_id', 'root_run_id', 'invoke_depth', 'invoked_by_node_id', 'context']);
        });
    }

    private function migrateLegacyAgentNodes(): void
    {
        if (! Schema::hasTable('agent_automations')) {
            return;
        }

        DB::table('agent_automations')
            ->select(['id', 'agent_id', 'flow_graph'])
            ->orderBy('id')
            ->chunk(50, function ($rows): void {
                foreach ($rows as $row) {
                    $graph = json_decode((string) $row->flow_graph, true);
                    if (! is_array($graph) || ! is_array($graph['nodes'] ?? null)) {
                        continue;
                    }

                    $ownerId = $row->agent_id;
                    $dirty = false;

                    foreach ($graph['nodes'] as $index => $node) {
                        if (! is_array($node) || ($node['type'] ?? '') !== 'agent') {
                            continue;
                        }
                        if (filled($node['agent_id'] ?? null)) {
                            continue;
                        }
                        if ($ownerId === null) {
                            continue;
                        }
                        $graph['nodes'][$index]['agent_id'] = $ownerId;
                        $dirty = true;
                    }

                    if ($dirty) {
                        DB::table('agent_automations')->where('id', $row->id)->update([
                            'flow_graph' => json_encode($graph),
                        ]);
                    }
                }
            });
    }
};
