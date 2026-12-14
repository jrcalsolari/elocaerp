<?php

use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Situação escolhida (status_definitions.id) ao lado do estado base (coluna status).
 * Fase expand: coluna nula; o preenchimento é feito por status:backfill (fila, por tenant).
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = [
        'commercial_documents',
        'financial_titles',
        'billing_cycles',
        'bank_slips',
        'fiscal_documents',
        'field_visits',
        'field_pendings',
        'field_expenses',
        'partners',
        'products',
        'assets',
        'inbound_webhooks',
        'inbound_webhook_deliveries',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'status_definition_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignUuid('status_definition_id')->nullable()->after('status')
                    ->comment(ColumnCommentBuilder::make('Situação do registro (sub-situação do estado base gravado em status)')
                        ->fk('status_definitions')
                        ->build())
                    ->constrained('status_definitions')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'status_definition_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('status_definition_id');
            });
        }
    }
};
