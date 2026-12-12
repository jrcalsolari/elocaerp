<?php

namespace App\Construtor\Schema;

use Illuminate\Support\Str;

class SchemaCompiler
{
    public function __construct(
        private readonly SchemaArtifactsStorage $storage,
        private readonly SchemaOperationValidator $validator,
    ) {}

    /**
     * @param  array<string, mixed>  $operation
     */
    public function migrationFilename(array $operation, int $sequence = 0): string
    {
        $action = (string) ($operation['action'] ?? 'op');
        $slug = (string) ($operation['slug'] ?? 'table');
        $timestamp = now()->format('Y_m_d_His');
        $order = str_pad((string) max(0, $sequence), 3, '0', STR_PAD_LEFT);

        return "{$timestamp}_{$order}_construtor_{$action}_{$slug}.php";
    }

    /**
     * @param  array<string, mixed>  $operation
     */
    public function compileMigration(array $operation): string
    {
        return match ($operation['action'] ?? null) {
            'create_table' => $this->compileCreateTable($operation),
            'alter_table' => $this->compileAlterTable($operation),
            default => throw new \InvalidArgumentException('Operação de schema não suportada.'),
        };
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function compileModelArtifact(string $slug, array $definition): string
    {
        $className = Str::studly($slug);
        $tableName = $this->validator->physicalTableName($slug);
        $fillable = collect($definition['columns'] ?? [])
            ->pluck('name')
            ->filter(fn ($name) => is_string($name))
            ->map(fn (string $name) => "'{$name}'")
            ->implode(', ');

        return <<<PHP
<?php

/**
 * Artifact gerado pelo Construtor Schema Store — não autoloaded em runtime.
 * Tabela física: {$tableName}
 */
namespace App\\Construtor\\Schema\\Artifacts\\Models;

use App\\Models\\Model;

class {$className} extends Model
{
    protected \$table = '{$tableName}';

    protected \$fillable = [{$fillable}];
}

PHP;
    }

    /**
     * @param  array<string, mixed>  $operation
     */
    private function compileCreateTable(array $operation): string
    {
        $slug = (string) $operation['slug'];
        $tableName = $this->validator->physicalTableName($slug);
        $label = addslashes((string) ($operation['label'] ?? $slug));
        $columns = is_array($operation['columns'] ?? null) ? $operation['columns'] : [];

        $columnLines = collect($columns)
            ->map(fn (array $column) => $this->blueprintColumnLine($column))
            ->implode("\n");

        return <<<PHP
<?php

use App\\Support\\Schema\\SchemaComments;
use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{$tableName}', function (Blueprint \$table) {
            \$table->uuid('id')->primary()->comment(SchemaComments::PK);
{$columnLines}
            \$table->timestamps();

            \$table->comment('{$label} — tabela extensão do construtor de telas');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{$tableName}');
    }
};

PHP;
    }

    /**
     * @param  array<string, mixed>  $operation
     */
    private function compileAlterTable(array $operation): string
    {
        $slug = (string) $operation['slug'];
        $tableName = $this->validator->physicalTableName($slug);
        $columns = is_array($operation['add_columns'] ?? null) ? $operation['add_columns'] : [];

        $columnLines = collect($columns)
            ->map(fn (array $column) => $this->blueprintColumnLine($column))
            ->implode("\n");

        return <<<PHP
<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('{$tableName}', function (Blueprint \$table) {
{$columnLines}
        });
    }

    public function down(): void
    {
        Schema::table('{$tableName}', function (Blueprint \$table) {
            // Reversão manual se necessário — colunas extensão não são dropadas automaticamente.
        });
    }
};

PHP;
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function blueprintColumnLine(array $column): string
    {
        $name = (string) ($column['name'] ?? 'column');
        $type = (string) ($column['type'] ?? 'string');
        $nullable = (bool) ($column['nullable'] ?? false);
        $required = (bool) ($column['required'] ?? false);
        $comment = addslashes((string) ($column['comment'] ?? $name));
        $nullableSuffix = ($nullable || ! $required) ? '->nullable()' : '';

        $definition = match ($type) {
            'string' => "\$table->string('{$name}'){$nullableSuffix}",
            'text' => "\$table->text('{$name}'){$nullableSuffix}",
            'integer' => "\$table->integer('{$name}'){$nullableSuffix}",
            'decimal' => "\$table->decimal('{$name}', 15, 2){$nullableSuffix}",
            'boolean' => "\$table->boolean('{$name}')".($nullable ? '->nullable()' : '->default(false)'),
            'date' => "\$table->date('{$name}'){$nullableSuffix}",
            'datetime' => "\$table->dateTime('{$name}'){$nullableSuffix}",
            'uuid' => "\$table->uuid('{$name}'){$nullableSuffix}",
            'json' => "\$table->json('{$name}'){$nullableSuffix}",
            default => "\$table->string('{$name}'){$nullableSuffix}",
        };

        if (isset($column['fk']) && is_string($column['fk']) && preg_match('/^([a-z][a-z0-9_]*)\.id$/', $column['fk'], $matches)) {
            $target = $matches[1];
            $definition .= "->comment('{$comment}. FK: {$target}.id')";
        } else {
            $definition .= "->comment('{$comment}')";
        }

        return '            '.$definition.';';
    }
}
