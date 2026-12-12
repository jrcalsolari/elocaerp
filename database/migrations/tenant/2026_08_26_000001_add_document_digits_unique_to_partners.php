<?php

use App\Models\Partner;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('partners', 'document_digits')) {
            Schema::table('partners', function (Blueprint $table) {
                $table->string('document_digits', 14)->nullable()->after('document')
                    ->comment('CPF/CNPJ apenas dígitos — chave de unicidade');
            });
        }

        Partner::query()
            ->whereNotNull('document')
            ->whereNull('merged_into_id')
            ->cursor()
            ->each(function (Partner $partner): void {
                $digits = BrazilianInputNormalizer::digitsOnly($partner->getRawOriginal('document') ?? $partner->document);

                if ($digits !== null && $digits !== '') {
                    $partner->forceFill(['document_digits' => $digits])->saveQuietly();
                }
            });

        if (! $this->indexExists('partners', 'partners_document_digits_unique')) {
            $duplicateDigits = DB::table('partners')
                ->select('document_digits')
                ->whereNotNull('document_digits')
                ->groupBy('document_digits')
                ->havingRaw('COUNT(*) > 1')
                ->pluck('document_digits');

            foreach ($duplicateDigits as $digits) {
                $keepId = Partner::query()
                    ->where('document_digits', $digits)
                    ->orderBy('id')
                    ->value('id');

                Partner::query()
                    ->where('document_digits', $digits)
                    ->where('id', '!=', $keepId)
                    ->update(['document_digits' => null]);
            }

            Schema::table('partners', function (Blueprint $table) {
                $table->unique('document_digits', 'partners_document_digits_unique');
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            $result = Schema::getConnection()->selectOne(
                "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND name = ? LIMIT 1",
                [$table, $indexName]
            );

            return $result !== null;
        }

        $databaseName = Schema::getConnection()->getDatabaseName();

        $result = Schema::getConnection()->selectOne(
            'SELECT COUNT(*) AS aggregate FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?',
            [$databaseName, $table, $indexName]
        );

        return (int) ($result->aggregate ?? 0) > 0;
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropUnique('partners_document_digits_unique');
            $table->dropColumn('document_digits');
        });
    }
};
