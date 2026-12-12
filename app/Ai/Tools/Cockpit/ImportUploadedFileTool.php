<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\Files\ConversationFiles;
use App\Ai\Support\Files\UploadedFileReader;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\PartnerRoleKind;
use App\Services\Platform\DataImportService;
use App\Support\Import\ImportSchemaRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Stringable;

/**
 * Importa uma planilha enviada na conversa para um cadastro do ERP (parceiros, produtos,
 * títulos financeiros, colaboradores de campo), com a mesma regra da tela de importação.
 *
 * Mapeamento inválido ou sem permissão volta erro na hora; mapeamento válido vira um card de
 * confirmação com a prévia (linhas, erros, exemplos) e só grava depois que o usuário confirma.
 */
class ImportUploadedFileTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    private const PARTNER_FLAG_ROLE = [
        'is_client' => PartnerRoleKind::Client,
        'is_supplier' => PartnerRoleKind::Supplier,
        'is_lead' => PartnerRoleKind::Lead,
        'is_carrier' => PartnerRoleKind::Carrier,
        'is_employee' => PartnerRoleKind::Employee,
        'is_representative' => PartnerRoleKind::Representative,
    ];

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly UploadedFileReader $reader,
        private readonly DataImportService $importer,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        $targets = [];

        foreach (array_keys(DataImportService::TYPES) as $type) {
            $targets[] = $type.' ('.implode(', ', array_map(
                fn (array $field) => $field['key'].($field['required'] ? '*' : ''),
                ImportSchemaRegistry::fields($type),
            )).')';
        }

        return 'Importa uma planilha (CSV/XLSX) enviada nesta conversa para um cadastro do ERP. '
            .'Antes, leia o arquivo com ReadUploadedFileTool para ver as colunas. '
            .'target e campos do ERP (* obrigatório): '.implode('; ', $targets).'. '
            .'column_map: campo do ERP → nome exato da coluna do arquivo. partner_flag para parceiros: '.implode(', ', DataImportService::PARTNER_FLAGS).' (padrão is_client). '
            .'Gera um card de confirmação com a prévia; nada é gravado antes de o usuário confirmar na tela.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        return $this->problems($request) !== null ? null : ($this->approvalRequirement ?? Approval::required());
    }

    public function handle(Request $request): Stringable|string
    {
        if (($problem = $this->problems($request)) !== null) {
            return $this->json($problem);
        }

        [$file, $content] = $this->load($request);
        $result = $this->importer->import(
            (string) $request['target'],
            $content['header'],
            $content['rows'],
            $this->columnMap($request),
            $this->options($request),
        );
        $labels = DataImportService::TYPES[(string) $request['target']];

        return $this->json([
            'name' => $file['name'],
            'imported' => $result['rows'],
            'errors' => array_slice($result['errors'], 0, 20),
            'error_count' => count($result['errors']),
            'message' => $result['rows'].' '.($result['rows'] === 1 ? $labels['singular'] : $labels['plural']).' importado(s) de "'.$file['name'].'"'
                .($result['errors'] === [] ? '.' : '; '.count($result['errors']).' linha(s) com erro.'),
        ]);
    }

    /**
     * Prévia mostrada no card de confirmação.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<array{label: string, value: string, source: string}>
     */
    public function previewRows(array $arguments): array
    {
        $request = new Request($arguments);

        try {
            [$file, $content] = $this->load($request);
        } catch (RuntimeException $exception) {
            return [['label' => 'Erro', 'value' => $exception->getMessage(), 'source' => 'sistema']];
        }

        $target = (string) $request['target'];
        $preview = $this->importer->preview($target, $content['header'], $content['rows'], $this->columnMap($request), $this->options($request));
        $rows = [
            ['label' => 'Arquivo', 'value' => $file['name'], 'source' => 'arquivo'],
            ['label' => 'Destino', 'value' => DataImportService::TYPES[$target]['plural'].($target === 'partners' ? ' ('.$this->partnerFlag($request).')' : ''), 'source' => 'gia'],
            ['label' => 'Linhas no arquivo', 'value' => (string) count($content['rows']), 'source' => 'arquivo'],
            ['label' => 'Linhas com problema', 'value' => (string) count($preview['errors']), 'source' => 'sistema'],
        ];

        foreach ($this->columnMap($request) as $field => $column) {
            $rows[] = ['label' => 'Campo '.$field, 'value' => 'coluna "'.$column.'"', 'source' => 'gia'];
        }

        foreach ($preview['rows'] as $index => $row) {
            $rows[] = ['label' => 'Exemplo '.($index + 1), 'value' => json_encode($row, JSON_UNESCAPED_UNICODE) ?: '', 'source' => 'arquivo'];
        }

        foreach (array_slice($preview['errors'], 0, 3) as $error) {
            $rows[] = ['label' => 'Problema', 'value' => $error, 'source' => 'sistema'];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function problems(Request $request): ?array
    {
        $target = (string) ($request['target'] ?? '');

        if (! isset(DataImportService::TYPES[$target])) {
            return ['error' => 'target inválido. Opções: '.implode(', ', array_keys(DataImportService::TYPES)).'.'];
        }

        foreach ($this->requiredPermissions($request) as $permission) {
            if ($error = $this->checkPermission($permission)) {
                return json_decode($error, true);
            }
        }

        try {
            [, $content] = $this->load($request);
        } catch (RuntimeException $exception) {
            return ['error' => $exception->getMessage(), 'files' => ConversationFiles::summary($this->context->context)];
        }

        if ($content['rows'] === []) {
            return ['error' => 'A planilha não tem linhas de dados.'];
        }

        $errors = $this->importer->mappingErrors($target, $content['header'], $this->columnMap($request));

        return $errors === [] ? null : [
            'error' => 'Mapeamento inválido: '.implode(' ', $errors),
            'file_columns' => $content['header'],
            'erp_fields' => ImportSchemaRegistry::fields($target),
        ];
    }

    /**
     * @return list<string>
     */
    private function requiredPermissions(Request $request): array
    {
        return ['platform.import_export.create', match ((string) $request['target']) {
            'partners' => self::PARTNER_FLAG_ROLE[$this->partnerFlag($request)]->permission('create'),
            'products' => 'products.create',
            'financial_titles' => $this->user()->can('financial.receivables.create') ? 'financial.receivables.create' : 'financial.payables.create',
            default => 'field.technicians.create',
        }];
    }

    /**
     * @return array{0: array{id: string, key: string, name: string, mime: string, size: int}, 1: array{header: list<string>, rows: list<list<string>>}}
     */
    private function load(Request $request): array
    {
        $file = ConversationFiles::find($this->context->context, (string) ($request['file_id'] ?? ''));

        if ($file === null) {
            throw new RuntimeException('Arquivo não encontrado nesta conversa.');
        }

        $content = $this->reader->read($file['key'], $file['name'], filled($request['sheet'] ?? null) ? (string) $request['sheet'] : null);

        if ($content['kind'] !== 'table') {
            throw new RuntimeException('Só planilhas (CSV ou XLSX) podem ser importadas.');
        }

        return [$file, $content];
    }

    /**
     * @return array<string, string>
     */
    private function columnMap(Request $request): array
    {
        return array_filter(
            array_map(fn ($column) => trim((string) $column), (array) ($request['column_map'] ?? [])),
            fn (string $column) => $column !== '',
        );
    }

    /**
     * @return array{partner_flag: string}
     */
    private function options(Request $request): array
    {
        return ['partner_flag' => $this->partnerFlag($request)];
    }

    private function partnerFlag(Request $request): string
    {
        $flag = (string) ($request['partner_flag'] ?? 'is_client');

        return isset(self::PARTNER_FLAG_ROLE[$flag]) ? $flag : 'is_client';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'file_id' => $schema->string()->description('Id do arquivo enviado (ex.: arquivo_1).')->required(),
            'target' => $schema->string()->enum(array_keys(DataImportService::TYPES))->description('Cadastro de destino.')->required(),
            'column_map' => $schema->object()->description('Campo do ERP → nome exato da coluna no arquivo, ex.: {"name": "Razão Social", "document": "CNPJ"}.')->required(),
            'partner_flag' => $schema->string()->enum(DataImportService::PARTNER_FLAGS)->description('Papel dos parceiros importados (padrão is_client).'),
            'sheet' => $schema->string()->description('Aba do Excel (padrão: a primeira).'),
        ];
    }
}
