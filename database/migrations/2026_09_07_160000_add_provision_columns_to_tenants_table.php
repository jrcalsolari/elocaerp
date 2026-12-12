<?php

use App\Enums\TenantProvisionStatus;
use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('provision_status', 20)
                ->default(TenantProvisionStatus::Ready->value)
                ->after('address')
                ->comment(ColumnCommentBuilder::forEnum(
                    'Situação do provisionamento do banco da empresa',
                    TenantProvisionStatus::class,
                ));
            $table->unsignedTinyInteger('provision_progress')
                ->default(100)
                ->after('provision_status')
                ->comment('Percentual 0–100 do provisionamento (migrations e seed).');
            $table->string('provision_step')
                ->nullable()
                ->after('provision_progress')
                ->comment('Etapa atual do provisionamento (fila, banco, migration, seed).');
            $table->text('provision_error')
                ->nullable()
                ->after('provision_step')
                ->comment('Mensagem de erro se o provisionamento falhar.');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'provision_status',
                'provision_progress',
                'provision_step',
                'provision_error',
            ]);
        });
    }
};
