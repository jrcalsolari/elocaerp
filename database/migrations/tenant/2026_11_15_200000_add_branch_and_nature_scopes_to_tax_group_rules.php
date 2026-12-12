<?php

use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const RULE_TABLES = [
        'tax_group_icms_rules',
        'tax_group_ipi_rules',
        'tax_group_pis_rules',
        'tax_group_cofins_rules',
        'tax_group_ibs_cbs_rules',
    ];

    /**
     * @var array<string, string>
     */
    private const NATURE_PIVOTS = [
        'tax_group_icms_rules' => 'tax_group_icms_rule_natures',
        'tax_group_ipi_rules' => 'tax_group_ipi_rule_natures',
        'tax_group_pis_rules' => 'tax_group_pis_rule_natures',
        'tax_group_cofins_rules' => 'tax_group_cofins_rule_natures',
        'tax_group_ibs_cbs_rules' => 'tax_group_ibs_cbs_rule_natures',
    ];

    public function up(): void
    {
        foreach (self::RULE_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'branch_id')) {
                    $table->foreignUuid('branch_id')
                        ->nullable()
                        ->after('tax_group_id')
                        ->comment(ColumnCommentBuilder::make('Filial da regra (null = todas as filiais)')
                            ->fk('branches')
                            ->build())
                        ->constrained()->cascadeOnDelete();
                }

                if (! Schema::hasColumn($tableName, 'branch_scope')) {
                    $table->string('branch_scope', 40)->default('all')
                        ->after('branch_id')
                        ->comment('Chave de escopo da filial. Enum: all=Todas as filiais; value=UUID da filial em branch_id');
                }

                if ($tableName === 'tax_group_icms_rules' && ! Schema::hasColumn($tableName, 'state_scope')) {
                    $table->string('state_scope', 2)->default('')
                        ->after('state_code')
                        ->comment('UF destino normalizada para índice (vazio = regra ICMS padrão sem UF)');
                }
            });
        }

        foreach (self::NATURE_PIVOTS as $ruleTable => $pivotTable) {
            if (Schema::hasTable($pivotTable)) {
                continue;
            }

            Schema::create($pivotTable, function (Blueprint $table) use ($ruleTable, $pivotTable) {
                $table->uuid('id')->primary()->comment(SchemaComments::PK);
                $ruleFkColumn = match ($ruleTable) {
                    'tax_group_icms_rules' => 'tax_group_icms_rule_id',
                    'tax_group_ipi_rules' => 'tax_group_ipi_rule_id',
                    'tax_group_pis_rules' => 'tax_group_pis_rule_id',
                    'tax_group_cofins_rules' => 'tax_group_cofins_rule_id',
                    default => 'tax_group_ibs_cbs_rule_id',
                };

                $table->foreignUuid($ruleFkColumn)
                    ->comment(ColumnCommentBuilder::make('Regra tributária vinculada')
                        ->fk($ruleTable)
                        ->build())
                    ->constrained($ruleTable)->cascadeOnDelete();

                $table->foreignUuid('operation_nature_id')
                    ->comment(ColumnCommentBuilder::make('Natureza de operação aplicável à regra')
                        ->fk('operation_natures')
                        ->build())
                    ->constrained()->cascadeOnDelete();

                $table->timestamps();

                $uniqueIndex = match ($pivotTable) {
                    'tax_group_icms_rule_natures' => 'tg_icms_rule_nature_uq',
                    'tax_group_ipi_rule_natures' => 'tg_ipi_rule_nature_uq',
                    'tax_group_pis_rule_natures' => 'tg_pis_rule_nature_uq',
                    'tax_group_cofins_rule_natures' => 'tg_cofins_rule_nature_uq',
                    default => 'tg_ibs_rule_nature_uq',
                };

                $table->unique([$ruleFkColumn, 'operation_nature_id'], $uniqueIndex);
                $table->comment('Naturezas de operação vinculadas à regra (vazio na regra = todas as naturezas)');
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::NATURE_PIVOTS) as $pivotTable) {
            Schema::dropIfExists($pivotTable);
        }

        foreach (self::RULE_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'branch_id')) {
                    $table->dropConstrainedForeignId('branch_id');
                }
                if (Schema::hasColumn($tableName, 'branch_scope')) {
                    $table->dropColumn('branch_scope');
                }
                if ($tableName === 'tax_group_icms_rules' && Schema::hasColumn($tableName, 'state_scope')) {
                    $table->dropColumn('state_scope');
                }
            });
        }
    }
};
