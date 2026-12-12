<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_runs', function (Blueprint $table) {
            if (! Schema::hasColumn('agent_runs', 'skip_reason')) {
                $table->string('skip_reason', 64)->nullable()->after('status')->comment('Motivo estruturado quando status=skipped');
            }

            if (! Schema::hasColumn('agent_runs', 'evaluation_meta')) {
                $table->json('evaluation_meta')->nullable()->after('context')->comment('Metadados da avaliação do gatilho e do filtro');
            }
        });

        Schema::table('agent_runs', function (Blueprint $table) {
            if (! $this->indexExists('agent_runs', 'agent_runs_audit_list_idx')) {
                $table->index(['started_at', 'agent_automation_id'], 'agent_runs_audit_list_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('agent_runs', function (Blueprint $table) {
            if ($this->indexExists('agent_runs', 'agent_runs_audit_list_idx')) {
                $table->dropIndex('agent_runs_audit_list_idx');
            }

            if (Schema::hasColumn('agent_runs', 'evaluation_meta')) {
                $table->dropColumn('evaluation_meta');
            }

            if (Schema::hasColumn('agent_runs', 'skip_reason')) {
                $table->dropColumn('skip_reason');
            }
        });
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();

        if ($driver === 'sqlite') {
            $indexes = $connection->select("PRAGMA index_list('{$table}')");

            return collect($indexes)->contains(fn ($row) => ($row->name ?? '') === $indexName);
        }

        $database = $connection->getDatabaseName();
        $rows = $connection->select(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
            [$database, $table, $indexName],
        );

        return $rows !== [];
    }
};
