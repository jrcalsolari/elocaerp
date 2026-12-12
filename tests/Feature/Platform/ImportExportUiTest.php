<?php

use App\Support\Import\Readers\TabularFile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Grava o .xlsx baixado num arquivo temporário e devolve as linhas lidas pelo próprio leitor da importação.
 *
 * @return array{headers: list<string>, rows: array<int, list<string>>}
 */
function downloadedSheet($response): array
{
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('spreadsheetml');

    $path = tempnam(sys_get_temp_dir(), 'import-ui-').'.xlsx';
    $baseResponse = $response->baseResponse;
    file_put_contents($path, $baseResponse instanceof BinaryFileResponse
        ? file_get_contents($baseResponse->getFile()->getPathname())
        : $response->streamedContent());

    $file = TabularFile::open($path, 'planilha.xlsx');

    return ['headers' => $file->headers(), 'rows' => iterator_to_array($file->dataRows())];
}

test('modelo de importação traz os campos da tela em pt-BR, com obrigatórios marcados', function () {
    actingAsTenantUser();

    $sheet = downloadedSheet($this->get(route('imports.template', 'partners.clients')));

    expect($sheet['headers'])->toContain('Nome *')
        ->and($sheet['headers'])->toContain('CPF/CNPJ');
});

test('relatório de erros da simulação lista linha, coluna e motivo', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $key = 'demo/incoming/'.Str::uuid().'/clientes.csv';
    Storage::disk(config('filesystems.temporary_disk'))->put($key, "Nome;E-mail\n;sem-nome@test.com\n");

    $this->post(route('imports.store', 'partners.clients'), ['key' => $key, 'name' => 'clientes.csv'])->assertSessionHasNoErrors();
    $run = session('import_run');

    $this->put(route('imports.update', $run['id']), [
        'sheet' => $run['sheet'],
        'header_row' => 1,
        'column_map' => ['Nome' => 'name', 'E-mail' => 'email'],
        'options' => ['mode' => 'create_only', 'fk_policies' => []],
    ])->assertSessionHasNoErrors();

    expect(session('import_run')['error_count'])->toBeGreaterThan(0);

    $sheet = downloadedSheet($this->get(route('imports.errors', $run['id'])));
    $firstError = array_combine($sheet['headers'], array_values($sheet['rows'])[0]);

    expect($firstError)->toMatchArray(['Linha' => '2']);
});
