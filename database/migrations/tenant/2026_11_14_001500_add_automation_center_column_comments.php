<?php

use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $database = Schema::getConnection()->getDatabaseName();

        $comments = [
            'agent_automations.agent_id' => ColumnCommentBuilder::make('Agente dono do fluxo')->fk('agents')->build(),
            'agent_runs.agent_id' => ColumnCommentBuilder::make('Agente executado')->fk('agents')->build(),
            'agent_runs.agent_automation_id' => ColumnCommentBuilder::make('Automação que disparou')->fk('agent_automations')->build(),
            'agent_runs.started_at' => 'Início da execução',
            'agent_runs.finished_at' => 'Fim da execução',
            'automation_connection_actions.automation_connection_id' => ColumnCommentBuilder::make('Conexão HTTP')->fk('automation_connections')->build(),
            'automation_field_maps.automation_connection_action_id' => ColumnCommentBuilder::make('Ação da conexão')->fk('automation_connection_actions')->build(),
        ];

        foreach ($comments as $qualified => $newComment) {
            [$table, $column] = explode('.', $qualified, 2);

            $row = DB::selectOne(
                'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$database, $table, $column],
            );

            if ($row === null) {
                continue;
            }

            $nullability = $row->IS_NULLABLE === 'YES' ? 'NULL' : 'NOT NULL';
            $default = $this->defaultSql($row->COLUMN_DEFAULT, (string) $row->EXTRA);
            $extra = str_contains((string) $row->EXTRA, 'auto_increment') ? ' AUTO_INCREMENT' : '';

            DB::statement(sprintf(
                'ALTER TABLE `%s` MODIFY `%s` %s %s%s%s COMMENT %s',
                $table,
                $column,
                $row->COLUMN_TYPE,
                $nullability,
                $default,
                $extra,
                $this->quote((string) $newComment),
            ));
        }
    }

    public function down(): void
    {
        //
    }

    private function quote(string $value): string
    {
        return DB::getPdo()->quote($value);
    }

    private function defaultSql(mixed $default, string $extra): string
    {
        if ($default === null) {
            return '';
        }

        if ($default === 'CURRENT_TIMESTAMP') {
            return ' DEFAULT CURRENT_TIMESTAMP';
        }

        if (is_numeric($default)) {
            return ' DEFAULT '.$default;
        }

        return ' DEFAULT '.$this->quote((string) $default);
    }
};
