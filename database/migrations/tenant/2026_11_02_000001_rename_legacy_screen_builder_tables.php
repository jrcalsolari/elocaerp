<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nomes anteriores, gravados só para renomear bancos que já migraram.
     *
     * @var array<string, string>
     */
    private const TABLES = [
        'elocable_messages' => 'construtor_messages',
        'elocable_conversations' => 'construtor_conversations',
        'elocable_page_files' => 'construtor_page_files',
        'elocable_page_versions' => 'construtor_page_versions',
        'elocable_connections' => 'construtor_connections',
        'elocable_schema_tables' => 'construtor_schema_tables',
        'elocable_pages' => 'construtor_pages',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $from => $to) {
            if (Schema::hasTable($from) && Schema::hasTable($to) && DB::table($to)->count() === 0) {
                Schema::drop($to);
            }

            if (Schema::hasTable($from) && ! Schema::hasTable($to)) {
                Schema::rename($from, $to);
            }
        }

        $this->retargetMigrationRecords();
        $this->rewriteStoredCopy();
        $this->renamePermissions();
        $this->rewriteMysqlComments();
    }

    private function retargetMigrationRecords(): void
    {
        if (! Schema::hasTable('migrations')) {
            return;
        }

        DB::table('migrations')
            ->where('migration', 'like', '%elocable%')
            ->orderBy('id')
            ->lazyById()
            ->each(function (object $row): void {
                $renamed = str_replace('elocable', 'construtor', (string) $row->migration);

                if (DB::table('migrations')->where('migration', $renamed)->exists()) {
                    DB::table('migrations')->where('id', $row->id)->delete();

                    return;
                }

                DB::table('migrations')->where('id', $row->id)->update([
                    'migration' => $renamed,
                ]);
            });
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $from => $to) {
            if (Schema::hasTable($to) && ! Schema::hasTable($from)) {
                Schema::rename($to, $from);
            }
        }
    }

    private function rewriteStoredCopy(): void
    {
        if (Schema::hasTable('construtor_pages') && Schema::hasColumn('construtor_pages', 'required_permissions')) {
            $this->rewriteColumn('construtor_pages', 'required_permissions');
        }

        if (Schema::hasTable('construtor_page_files') && Schema::hasColumn('construtor_page_files', 'content')) {
            $this->rewriteColumn('construtor_page_files', 'content', rehash: true);
        }

        if (Schema::hasTable('construtor_page_versions') && Schema::hasColumn('construtor_page_versions', 'files_snapshot')) {
            $this->rewriteColumn('construtor_page_versions', 'files_snapshot');
        }
    }

    private function rewriteColumn(string $table, string $column, bool $rehash = false): void
    {
        DB::table($table)
            ->where(function ($query) use ($column) {
                $query->where($column, 'like', '%elocable%')
                    ->orWhere($column, 'like', '%Elocable%')
                    ->orWhere($column, 'like', '%ELOCABLE%');
            })
            ->lazyById()
            ->each(function (object $row) use ($table, $column, $rehash): void {
                $value = (string) $row->{$column};
                $updated = $this->renameTokens($value);

                if ($updated === $value) {
                    return;
                }

                $payload = [$column => $updated];

                if ($rehash) {
                    $payload['hash'] = hash('sha256', $updated);
                }

                DB::table($table)->where('id', $row->id)->update($payload);
            });
    }

    private function renamePermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasColumn('permissions', 'name')) {
            return;
        }

        DB::table('permissions')
            ->where('name', 'like', 'elocable.%')
            ->lazyById()
            ->each(function (object $permission): void {
                DB::table('permissions')->where('id', $permission->id)->update([
                    'name' => preg_replace('/^elocable\./', 'construtor.', (string) $permission->name),
                ]);
            });
    }

    private function rewriteMysqlComments(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $database = Schema::getConnection()->getDatabaseName();

        $tables = DB::select(
            'SELECT TABLE_NAME, TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_COMMENT LIKE ?',
            [$database, '%locable%'],
        );

        foreach ($tables as $table) {
            $comment = $this->renameTokens((string) $table->TABLE_COMMENT);
            DB::statement(
                'ALTER TABLE `'.$table->TABLE_NAME.'` COMMENT = '.$this->quote($comment),
            );
        }

        $columns = DB::select(
            'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND COLUMN_COMMENT LIKE ?',
            [$database, '%locable%'],
        );

        foreach ($columns as $column) {
            if (str_contains((string) $column->EXTRA, 'GENERATED') || str_contains((string) $column->EXTRA, 'VIRTUAL')) {
                continue;
            }

            $comment = $this->quote($this->renameTokens((string) $column->COLUMN_COMMENT));
            $nullability = $column->IS_NULLABLE === 'YES' ? 'NULL' : 'NOT NULL';
            $default = $this->defaultSql($column->COLUMN_DEFAULT, (string) $column->EXTRA);
            $extra = str_contains((string) $column->EXTRA, 'auto_increment') ? ' AUTO_INCREMENT' : '';

            DB::statement(sprintf(
                'ALTER TABLE `%s` MODIFY `%s` %s %s%s%s COMMENT %s',
                $column->TABLE_NAME,
                $column->COLUMN_NAME,
                $column->COLUMN_TYPE,
                $nullability,
                $default,
                $extra,
                $comment,
            ));
        }
    }

    private function defaultSql(mixed $default, string $extra): string
    {
        if (str_contains($extra, 'DEFAULT_GENERATED')) {
            return '';
        }

        if ($default === null) {
            return '';
        }

        $value = (string) $default;

        if (in_array(strtoupper($value), ['CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP(6)'], true)) {
            return ' DEFAULT '.$value;
        }

        return ' DEFAULT '.$this->quote($value);
    }

    private function renameTokens(string $value): string
    {
        return str_replace(
            ['Elocable', 'ELOCABLE', 'elocable'],
            ['Construtor', 'CONSTRUTOR', 'construtor'],
            $value,
        );
    }

    private function quote(string $value): string
    {
        return Schema::getConnection()->getPdo()->quote($value);
    }
};
