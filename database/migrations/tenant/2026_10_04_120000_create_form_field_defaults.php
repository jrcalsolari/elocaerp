<?php

use App\Models\Permission;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_field_defaults', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('entity_type', 30)
                ->comment('Entidade do cadastro (partner, product, etc.)');
            $table->string('scope', 30)
                ->comment('Escopo da configuração (generic, clients, product, etc.)');
            $table->string('field_key', 100)
                ->comment('Chave do campo escalares do formulário');
            $table->string('audience', 20)
                ->comment('Tipo de pessoa ou * para valor global do escopo (ex.: type inicial)');
            $table->json('value')
                ->comment('Valor padrão serializado (boolean, string, number, uuid)');
            $table->timestamps();

            $table->unique(['entity_type', 'scope', 'field_key', 'audience']);
            $table->comment('Valores padrão de campos nativos configurados pelo tenant por cadastro/escopo');
        });

        foreach (['settings.form_field_defaults.view', 'settings.form_field_defaults.update'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('form_field_defaults');

        Permission::query()
            ->whereIn('name', ['settings.form_field_defaults.view', 'settings.form_field_defaults.update'])
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
