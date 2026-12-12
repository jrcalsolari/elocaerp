<?php

use App\Support\Schema\SchemaComments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_documents', function (Blueprint $table) {
            $table->string('access_key', 50)->nullable()->change()
                ->comment('Chave de acesso NF-e/NFC-e (44) ou NFS-e nacional (50)');
            $table->string('status_code', 20)->nullable()->after('status')
                ->comment('Código de retorno SEFAZ/ADN (cStat ou equivalente)');
            $table->string('status_message')->nullable()->after('status_code')
                ->comment('Mensagem de retorno SEFAZ/ADN (xMotivo ou equivalente)');
            $table->string('receipt', 30)->nullable()->after('protocol')
                ->comment('Número do recibo de lote NF-e assíncrona (nRec)');
            $table->string('environment', 20)->nullable()->after('series')
                ->comment('Ambiente de emissão: homologation ou production');
        });

        Schema::create('fiscal_number_sequences', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment(SchemaComments::PK);
            $table->foreignUuid('branch_id')
                ->comment('Filial emissora da sequência fiscal')
                ->constrained('branches')->cascadeOnDelete();
            $table->string('type', 10)
                ->comment('Tipo DF-e: nfe, nfce ou nfse');
            $table->string('series', 5)
                ->comment('Série fiscal (1–3 NF-e/NFC-e; até 5 NFS-e)');
            $table->string('environment', 20)
                ->comment('Ambiente: homologation ou production');
            $table->unsignedBigInteger('next_number')->default(1)
                ->comment('Próximo número a alocar na transmissão');
            $table->timestamps();

            $table->unique(['branch_id', 'type', 'series', 'environment'], 'fiscal_seq_unique');
            $table->comment('Sequências de numeração fiscal por filial, tipo, série e ambiente');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_number_sequences');

        Schema::table('fiscal_documents', function (Blueprint $table) {
            $table->dropColumn(['status_code', 'status_message', 'receipt', 'environment']);
            $table->string('access_key', 44)->nullable()->change()
                ->comment('Chave de acesso da NF-e/NFS-e. Formato: 44 dígitos');
        });
    }
};
