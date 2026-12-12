<?php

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

        DB::statement("ALTER TABLE fiscal_documents MODIFY xml_content MEDIUMTEXT NULL COMMENT 'XML autorizado ou rascunho do documento'");
        DB::statement("ALTER TABLE fiscal_document_events MODIFY xml_content MEDIUMTEXT NULL COMMENT 'XML do evento fiscal'");
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE fiscal_documents MODIFY xml_content TEXT NULL COMMENT 'XML autorizado ou rascunho do documento'");
        DB::statement("ALTER TABLE fiscal_document_events MODIFY xml_content TEXT NULL COMMENT 'XML do evento fiscal'");
    }
};
