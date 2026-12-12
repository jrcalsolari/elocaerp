<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Models\ImportRun;
use App\Support\Export\TabularExportData;
use App\Support\Export\TabularFileWriter;
use App\Support\Import\ImportableEntity;
use App\Support\Import\ImportFieldCatalog;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Arquivos de apoio do assistente: modelo de planilha do cadastro e relatório de erros da simulação.
 * Saem pelo {@see TabularFileWriter}, que entrega por URL assinada quando passam do limite do Lambda.
 */
class ImportReportService
{
    public function __construct(
        private readonly TabularFileWriter $writer,
        private readonly ImportFieldCatalog $catalog,
    ) {}

    public function errors(ImportRun $run): Response
    {
        $data = new TabularExportData(
            title: 'Erros da importação',
            columns: [
                ['key' => 'row', 'label' => 'Linha'],
                ['key' => 'column', 'label' => 'Coluna do arquivo'],
                ['key' => 'field', 'label' => 'Campo'],
                ['key' => 'value', 'label' => 'Valor'],
                ['key' => 'message', 'label' => 'Erro'],
            ],
            rows: array_map(fn (array $error) => array_map('strval', $error), $run->errors ?? []),
        );

        $base = Str::slug(pathinfo($run->file_name, PATHINFO_FILENAME)) ?: 'importacao';

        return $this->writer->downloadXlsx($data, "erros-{$base}.xlsx");
    }

    /**
     * Planilha vazia com os campos da tela como cabeçalho (os nomes já casam no de/para automático).
     */
    public function template(ImportableEntity $entity): Response
    {
        $columns = [];

        foreach ($this->catalog->fields($entity) as $field) {
            if (in_array($field['group'], ['main', 'relation', 'custom'], true)) {
                $columns[] = ['key' => $field['key'], 'label' => $field['label'].($field['required'] ? ' *' : '')];
            }
        }

        $data = new TabularExportData(title: $entity->label(), columns: $columns, rows: []);

        return $this->writer->downloadXlsx($data, 'modelo-'.Str::slug($entity->label()).'.xlsx');
    }
}
