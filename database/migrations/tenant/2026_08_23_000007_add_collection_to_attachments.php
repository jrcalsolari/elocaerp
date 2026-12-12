<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attachments')) {
            return;
        }

        if (! Schema::hasColumn('attachments', 'collection')) {
            Schema::table('attachments', function (Blueprint $table) {
                $table->string('collection')->default('default')->after('filename')
                    ->comment('Coleção lógica do anexo (ex.: photos, documents, default)');
            });
        }

        DB::table('attachments')
            ->where(function ($query) {
                $query->whereNull('collection')->orWhere('collection', '');
            })
            ->update(['collection' => 'photos']);
    }

    public function down(): void
    {
        if (Schema::hasTable('attachments') && Schema::hasColumn('attachments', 'collection')) {
            Schema::table('attachments', function (Blueprint $table) {
                $table->dropColumn('collection');
            });
        }
    }
};
