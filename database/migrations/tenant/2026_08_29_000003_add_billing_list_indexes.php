<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_cycles', function (Blueprint $table) {
            $table->index(['commercial_document_id', 'status', 'due_date'], 'billing_cycles_doc_status_due_idx');
        });

        Schema::table('commercial_document_parties', function (Blueprint $table) {
            $table->index(['commercial_document_id', 'role', 'partner_id'], 'doc_parties_doc_role_partner_idx');
        });

        Schema::table('financial_titles', function (Blueprint $table) {
            $table->index('billing_cycle_id', 'financial_titles_billing_cycle_idx');
        });
    }

    public function down(): void
    {
        Schema::table('billing_cycles', function (Blueprint $table) {
            $table->dropIndex('billing_cycles_doc_status_due_idx');
        });

        Schema::table('commercial_document_parties', function (Blueprint $table) {
            $table->dropIndex('doc_parties_doc_role_partner_idx');
        });

        Schema::table('financial_titles', function (Blueprint $table) {
            $table->dropIndex('financial_titles_billing_cycle_idx');
        });
    }
};
