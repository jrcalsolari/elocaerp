<?php

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\Exports\AiExportStore;
use App\Ai\Support\Files\UploadedFileReader;
use App\Ai\Support\ScreenApprovalExecutor;
use App\Ai\Tools\Cockpit\ExportErpDataTool;
use App\Ai\Tools\Cockpit\ImportUploadedFileTool;
use App\Ai\Tools\Cockpit\OpenErpScreenTool;
use App\Ai\Tools\Cockpit\ReadUploadedFileTool;
use App\Models\Partner;
use App\Reports\ReportCatalog;
use App\Services\Ai\CockpitVoiceChatService;
use App\Services\Platform\DataImportService;
use App\Support\Export\TabularExportData;
use App\Support\Export\TabularFileWriter;
use App\Support\Storage\TemporaryObjectTransfer;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

/**
 * Troca o bucket temporário por um dublê que guarda o que seria enviado.
 */
function fakeExportStore(): object
{
    $store = new class(app(TabularFileWriter::class), app(TemporaryObjectTransfer::class)) extends AiExportStore
    {
        public ?TabularExportData $data = null;

        public function store(TabularExportData $data, string $format): array
        {
            $this->data = $data;

            return ['url' => 'https://bucket.test/arquivo', 'filename' => 'arquivo.'.$format, 'format' => $format, 'rows' => count($data->rows), 'bytes' => 10, 'expires_at' => now()->addMinutes(15)->toIso8601String()];
        }
    };

    app()->instance(AiExportStore::class, $store);

    return $store;
}

/**
 * Leitor de arquivo que devolve uma planilha fixa (sem bucket).
 *
 * @param  list<string>  $header
 * @param  list<list<string>>  $rows
 */
function fakeUploadedSheet(array $header, array $rows): void
{
    app()->instance(UploadedFileReader::class, new class(app(TemporaryObjectTransfer::class), $header, $rows) extends UploadedFileReader
    {
        public function __construct($transfer, private array $header, private array $rows)
        {
            parent::__construct($transfer);
        }

        public function read(string $key, string $name, ?string $sheet = null): array
        {
            return ['kind' => 'table', 'sheets' => ['Planilha'], 'sheet' => 'Planilha', 'header' => $this->header, 'rows' => $this->rows];
        }
    });
}

function contextWithFile(): AiAssistantContext
{
    return AiAssistantContext::fromArray([
        'route' => 'cockpit.index',
        'files' => [['id' => 'arquivo_1', 'key' => 'demo/incoming/x/clientes.csv', 'name' => 'clientes.csv', 'mime' => 'text/csv', 'size' => 10]],
    ]);
}

test('exportação gera arquivo com todos os registros e cabeçalhos em português', function () {
    $store = fakeExportStore();

    $payload = json_decode((string) app(ExportErpDataTool::class)->handle(new Request(['entity' => 'clientes'])), true);

    expect($payload['attachment']['type'])->toBe('download')
        ->and($payload['attachment']['url'])->toBe('https://bucket.test/arquivo')
        ->and($payload['rows'])->toBe(Partner::query()->where('is_client', true)->count())
        ->and(array_column($store->data->columns, 'label'))->toContain('Nome');
});

test('exportação recusa formato desconhecido', function () {
    fakeExportStore();

    expect(json_decode((string) app(ExportErpDataTool::class)->handle(new Request(['entity' => 'clientes', 'format' => 'docx'])), true)['error'])
        ->toContain('xlsx, csv, pdf');
});

test('abrir tela resolve o menu real e valida o filtro TQL', function () {
    $tool = app(OpenErpScreenTool::class);

    $ok = json_decode((string) $tool->handle(new Request(['screen' => 'contas a receber', 'tql' => 'status = "overdue"'])), true);
    $invalid = json_decode((string) $tool->handle(new Request(['screen' => 'contas a receber', 'tql' => 'cor = "azul"'])), true);
    $unknown = json_decode((string) $tool->handle(new Request(['screen' => 'grutas'])), true);

    expect($ok['attachment'])->toMatchArray(['type' => 'open_screen', 'route' => 'financial.titles.receivable', 'params' => ['tql' => 'status = "overdue"']])
        ->and($invalid['error'])->toContain('cor')
        ->and($invalid['fields'])->toHaveKey('status')
        ->and($unknown['error'])->toContain('não encontrada')
        ->and($unknown['options'])->toContain('Atendimentos › Chamados');
});

test('abrir relatório pronto leva os filtros pedidos', function () {
    $report = collect(ReportCatalog::all())->first(fn ($report) => in_array($report->hub, ReportCatalog::hubKeysForCompany(), true));

    $payload = json_decode((string) app(OpenErpScreenTool::class)->handle(new Request([
        'report_id' => $report->id,
        'report_filters' => ['date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'senha' => 'x'],
    ])), true);

    expect($payload['attachment'])->toMatchArray(['type' => 'open_report', 'report_id' => $report->id])
        ->and($payload['attachment']['filters'])->toBe(['date_from' => '2026-01-01', 'date_to' => '2026-12-31']);
});

test('leitor converte CSV em latin-1 com ponto e vírgula e XLSX com datas', function () {
    $reader = app(UploadedFileReader::class);
    $csv = $reader->parse(mb_convert_encoding("Razão Social;CNPJ\nPadaria São José;12.345.678/0001-99\n", 'Windows-1252', 'UTF-8'), 'clientes.csv');

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    app(TabularFileWriter::class)->writeXlsxToPath($path, new TabularExportData('Teste', [['key' => 'a', 'label' => 'Nome'], ['key' => 'b', 'label' => 'Valor']], [['a' => 'Furadeira', 'b' => '120.5']]));
    $xlsx = $reader->parse((string) file_get_contents($path), 'produtos.xlsx');
    @unlink($path);

    expect($csv['header'])->toBe(['Razão Social', 'CNPJ'])
        ->and($csv['rows'])->toBe([['Padaria São José', '12.345.678/0001-99']])
        ->and($xlsx['header'])->toBe(['Nome', 'Valor'])
        ->and($xlsx['rows'])->toBe([['Furadeira', '120.5']]);
});

test('leitura de arquivo devolve linhas como objetos coluna→valor', function () {
    fakeUploadedSheet(['Nome', 'CNPJ'], [['Alfa Ltda', '1'], ['Beta Ltda', '2']]);

    $payload = json_decode((string) new ReadUploadedFileTool(contextWithFile(), app(UploadedFileReader::class))->handle(new Request(['file_id' => 'arquivo_1', 'limit' => 1])), true);

    expect($payload['total_rows'])->toBe(2)
        ->and($payload['rows'])->toBe([['Nome' => 'Alfa Ltda', 'CNPJ' => '1']])
        ->and($payload['has_more'])->toBeTrue();
});

test('importação com mapeamento inválido responde na hora, sem pedir confirmação', function () {
    fakeUploadedSheet(['Razão Social'], [['Alfa Ltda']]);
    $tool = new ImportUploadedFileTool(contextWithFile(), app(UploadedFileReader::class), app(DataImportService::class));
    $request = new Request(['file_id' => 'arquivo_1', 'target' => 'partners', 'column_map' => ['name' => 'Nome']]);

    expect($tool->shouldRequestApproval($request))->toBeNull()
        ->and(json_decode((string) $tool->handle($request), true)['error'])->toContain('não existe no arquivo');
});

test('importação válida pede confirmação e, confirmada, grava com o papel escolhido', function () {
    fakeUploadedSheet(['Razão Social', 'CNPJ'], [['Fornecedor GIA Um', ''], ['', ''], ['Fornecedor GIA Dois', '']]);
    $context = contextWithFile();
    $arguments = ['file_id' => 'arquivo_1', 'target' => 'partners', 'column_map' => ['name' => 'Razão Social'], 'partner_flag' => 'is_supplier'];
    $tool = new ImportUploadedFileTool($context, app(UploadedFileReader::class), app(DataImportService::class));

    expect($tool->shouldRequestApproval(new Request($arguments)))->not->toBeNull()
        ->and(collect($tool->previewRows($arguments))->firstWhere('label', 'Linhas no arquivo')['value'])->toBe('3');

    $result = app(ScreenApprovalExecutor::class)->execute(['tool' => 'ImportUploadedFileTool', 'arguments' => $arguments], $context);

    expect($result['errors'])->toBe([])
        ->and($result['imported'])->toBe(2)
        ->and(Partner::query()->where('name', 'Fornecedor GIA Dois')->value('is_supplier'))->toBeTrue();
});

test('valores em formato brasileiro são importados corretamente', function () {
    expect(app(DataImportService::class)->normalizeMoney('1.234,56'))->toBe(1234.56)
        ->and(app(DataImportService::class)->normalizeMoney('R$ 99,90'))->toBe(99.9)
        ->and(app(DataImportService::class)->normalizeMoney('1500.75'))->toBe(1500.75);
});

test('botões pedidos pelas tools vão para a mensagem da GIA', function () {
    $method = new ReflectionMethod(CockpitVoiceChatService::class, 'attachmentsFrom');

    $download = $method->invoke(app(CockpitVoiceChatService::class), json_encode(['attachment' => ['type' => 'download', 'url' => 'u']]));
    $ignored = $method->invoke(app(CockpitVoiceChatService::class), json_encode(['attachment' => ['type' => 'script']]));

    expect($download)->toBe([['type' => 'download', 'url' => 'u']])
        ->and($ignored)->toBe([]);
});
