<?php

use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ncms', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('code', 8)->comment('Código NCM da mercadoria. Formato: 8 dígitos');
            $table->text('description')->comment('Descrição oficial da NCM');
            $table->date('start_date')->nullable()->comment('Data de início de vigência da NCM');
            $table->date('end_date')->nullable()->comment('Data de fim de vigência da NCM');
            $table->string('act_type')->nullable()->comment('Tipo do ato legal que instituiu ou alterou a NCM');
            $table->string('act_number')->nullable()->comment('Número do ato legal (Resolução, Portaria, etc.)');
            $table->string('act_year')->nullable()->comment('Ano do ato legal');
            $table->timestamp('synced_at')->nullable()->comment('Data e hora da última sincronização com catálogo central');
            $table->timestamps();
            $table->softDeletes();

            $table->unique('code');
            $table->comment('Catálogo de NCMs (Nomenclatura Comum do Mercosul) do tenant');
        });

        $existingCodes = DB::table('products')
            ->whereNotNull('ncm')
            ->where('ncm', '!=', '')
            ->distinct()
            ->pluck('ncm');

        $codeToId = [];

        foreach ($existingCodes as $rawCode) {
            $code = preg_replace('/\D/', '', (string) $rawCode) ?? '';

            if (strlen($code) !== 8) {
                continue;
            }

            if (isset($codeToId[$code])) {
                continue;
            }

            $id = (string) Str::uuid();
            $codeToId[$code] = $id;

            DB::table('ncms')->insert([
                'id' => $id,
                'code' => $code,
                'description' => 'Importado do cadastro de produto',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('products', function (Blueprint $table) {
            $table->foreignUuid('ncm_id')->nullable()->after('unit')
                ->comment(ColumnCommentBuilder::make('NCM vinculada ao produto')
                    ->fk('ncms')
                    ->build())
                ->constrained('ncms')->nullOnDelete();
        });

        foreach ($codeToId as $code => $id) {
            DB::table('products')
                ->whereNotNull('ncm')
                ->where(function ($query) use ($code) {
                    $query->where('ncm', $code)
                        ->orWhere('ncm', substr($code, 0, 4).'.'.substr($code, 4, 2).'.'.substr($code, 6, 2));
                })
                ->update(['ncm_id' => $id]);
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('ncm');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('ncm', 8)->nullable()->after('unit')
                ->comment('Código NCM legado (texto — rollback da migration ncms)');
        });

        $products = DB::table('products')
            ->whereNotNull('ncm_id')
            ->get(['id', 'ncm_id']);

        $ncmCodes = DB::table('ncms')->pluck('code', 'id');

        foreach ($products as $product) {
            DB::table('products')
                ->where('id', $product->id)
                ->update(['ncm' => $ncmCodes[$product->ncm_id] ?? null]);
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ncm_id');
        });

        Schema::dropIfExists('ncms');
    }
};
