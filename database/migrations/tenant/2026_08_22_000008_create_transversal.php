<?php

use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('commentable_type')
                ->comment('Tipo da entidade comentada (polimórfico)');
            $table->uuid('commentable_id')
                ->comment('Identificador da entidade comentada');
            $table->index(['commentable_type', 'commentable_id']);
            $table->uuid('user_id')->nullable()
                ->comment('Autor do comentário. FK lógica: users.id');
            $table->string('user_name')->nullable()
                ->comment('Nome do autor quando usuário não está vinculado');
            $table->text('body')->comment('Texto do comentário');
            $table->timestamps();

            $table->comment('Comentários polimórficos em registros de negócio');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
