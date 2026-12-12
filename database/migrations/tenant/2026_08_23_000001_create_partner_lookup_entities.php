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
        Schema::create('partner_origins', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome do canal ou origem de captação (ex.: Site, Indicação)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('origem'));
            $table->timestamps();

            $table->comment('Catálogo de origens/canais de cadastro de parceiros');
        });

        Schema::create('partner_classifications', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->string('name')->comment('Nome da classificação comercial (ex.: A, Premium)');
            $table->boolean('active')->default(true)->comment(SchemaComments::activeFlag('classificação'));
            $table->timestamps();

            $table->comment('Catálogo de classificações comerciais de parceiros');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->foreignUuid('partner_origin_id')->nullable()->after('commercial_responsible_id')
                ->comment(ColumnCommentBuilder::make('Canal de origem do cadastro')
                    ->fk('partner_origins')
                    ->build())
                ->constrained('partner_origins')->nullOnDelete();
            $table->foreignUuid('partner_classification_id')->nullable()->after('partner_origin_id')
                ->comment(ColumnCommentBuilder::make('Classificação comercial do parceiro')
                    ->fk('partner_classifications')
                    ->build())
                ->constrained('partner_classifications')->nullOnDelete();
        });

        if (Schema::hasColumn('partners', 'origin')) {
            $this->migrateStringColumnToLookup('origin', 'partner_origins', 'partner_origin_id');
        }

        if (Schema::hasColumn('partners', 'classification')) {
            $this->migrateStringColumnToLookup('classification', 'partner_classifications', 'partner_classification_id');
        }

        Schema::table('partners', function (Blueprint $table) {
            if (Schema::hasColumn('partners', 'origin')) {
                $table->dropColumn('origin');
            }
            if (Schema::hasColumn('partners', 'classification')) {
                $table->dropColumn('classification');
            }
        });

        $now = now();

        foreach (['Indicação', 'Site', 'Google', 'Feira / evento', 'Telefone', 'Redes sociais', 'Parceiro comercial'] as $name) {
            DB::table('partner_origins')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'name' => $name,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (['A', 'B', 'C', 'Premium', 'Estratégico'] as $name) {
            DB::table('partner_classifications')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'name' => $name,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('origin')->nullable()->after('commercial_responsible_id')
                ->comment('Canal de origem legado (texto livre — rollback da migration de lookup)');
            $table->string('classification')->nullable()->after('origin')
                ->comment('Classificação comercial legada (texto livre — rollback da migration de lookup)');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_origin_id');
            $table->dropConstrainedForeignId('partner_classification_id');
        });

        Schema::dropIfExists('partner_classifications');
        Schema::dropIfExists('partner_origins');
    }

    private function migrateStringColumnToLookup(string $sourceColumn, string $lookupTable, string $foreignColumn): void
    {
        $values = DB::table('partners')
            ->whereNotNull($sourceColumn)
            ->where($sourceColumn, '!=', '')
            ->distinct()
            ->pluck($sourceColumn);

        $now = now();

        foreach ($values as $name) {
            $lookupId = DB::table($lookupTable)->where('name', $name)->value('id');

            if (! $lookupId) {
                $lookupId = (string) Str::uuid();

                DB::table($lookupTable)->insert([
                    'id' => $lookupId,
                    'name' => $name,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('partners')
                ->where($sourceColumn, $name)
                ->update([$foreignColumn => $lookupId]);
        }
    }
};
