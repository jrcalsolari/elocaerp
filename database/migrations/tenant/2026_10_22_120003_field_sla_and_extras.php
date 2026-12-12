<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sla_policies', function (Blueprint $table) {
            if (! Schema::hasColumn('sla_policies', 'field_targets')) {
                $table->json('field_targets')->nullable()->after('targets')
                    ->comment('Metas Field: dispatch_minutes e on_site_minutes por prioridade');
            }
        });

        Schema::table('commercial_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('commercial_documents', 'sla_policy_id')) {
                $table->foreignUuid('sla_policy_id')->nullable()->after('partner_address_id')
                    ->comment('Política SLA (chamados e O.S. Field)')
                    ->constrained('sla_policies')->nullOnDelete();
            }
        });

        Schema::table('field_visits', function (Blueprint $table) {
            if (! Schema::hasColumn('field_visits', 'sla_dispatch_due_at')) {
                $table->dateTime('sla_dispatch_due_at')->nullable()->after('scheduled_at')
                    ->comment('Prazo SLA de despacho/atribuição');
            }
            if (! Schema::hasColumn('field_visits', 'sla_on_site_due_at')) {
                $table->dateTime('sla_on_site_due_at')->nullable()->after('sla_dispatch_due_at')
                    ->comment('Prazo SLA de atendimento no local');
            }
            if (! Schema::hasColumn('field_visits', 'customer_signature')) {
                $table->text('customer_signature')->nullable()->after('impediment_notes')
                    ->comment('Assinatura do cliente (base64 ou token de captura)');
            }
            if (! Schema::hasColumn('field_visits', 'signed_at')) {
                $table->timestamp('signed_at')->nullable()->after('customer_signature')
                    ->comment('Data e hora da assinatura do cliente');
            }
        });

        Schema::table('field_technicians', function (Blueprint $table) {
            if (! Schema::hasColumn('field_technicians', 'device_push_token')) {
                $table->string('device_push_token')->nullable()->after('license_active')
                    ->comment('Token push para app mobile');
            }
        });
    }

    public function down(): void
    {
        Schema::table('field_technicians', function (Blueprint $table) {
            if (Schema::hasColumn('field_technicians', 'device_push_token')) {
                $table->dropColumn('device_push_token');
            }
        });

        Schema::table('field_visits', function (Blueprint $table) {
            foreach (['signed_at', 'customer_signature', 'sla_on_site_due_at', 'sla_dispatch_due_at'] as $col) {
                if (Schema::hasColumn('field_visits', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('commercial_documents', function (Blueprint $table) {
            if (Schema::hasColumn('commercial_documents', 'sla_policy_id')) {
                $table->dropConstrainedForeignId('sla_policy_id');
            }
        });

        Schema::table('sla_policies', function (Blueprint $table) {
            if (Schema::hasColumn('sla_policies', 'field_targets')) {
                $table->dropColumn('field_targets');
            }
        });
    }
};
