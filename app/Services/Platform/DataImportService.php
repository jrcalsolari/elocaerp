<?php

namespace App\Services\Platform;

use App\Enums\ControlMode;
use App\Enums\FinancialTitleType;
use App\Enums\PartnerType;
use App\Models\FieldTechnician;
use App\Models\Partner;
use App\Services\Field\FieldBackpackService;
use App\Services\Field\FieldLicenseService;
use App\Services\Financial\FinancialTitleService;
use App\Services\Partner\PartnerService;
use App\Services\Product\ProductService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\Import\ImportSchemaRegistry;
use InvalidArgumentException;

/**
 * Importação de planilhas (CSV/Excel já lidos em linhas) para os cadastros do ERP.
 *
 * Usada pela tela Plataforma › Importar/Exportar e pela GIA (arquivo enviado no chat).
 * Cada linha passa pelo serviço de domínio do cadastro; erros por linha não interrompem as demais.
 */
class DataImportService
{
    public const TYPES = [
        'partners' => ['singular' => 'parceiro', 'plural' => 'parceiros'],
        'products' => ['singular' => 'produto', 'plural' => 'produtos'],
        'financial_titles' => ['singular' => 'título financeiro', 'plural' => 'títulos financeiros'],
        'field_technicians' => ['singular' => 'colaborador de campo', 'plural' => 'colaboradores de campo'],
    ];

    public const PARTNER_FLAGS = ['is_client', 'is_supplier', 'is_lead', 'is_carrier', 'is_employee', 'is_representative'];

    public function __construct(
        private readonly CsvImportMapper $mapper,
        private readonly PartnerService $partners,
        private readonly ProductService $products,
        private readonly FinancialTitleService $titles,
        private readonly FieldLicenseService $licenses,
        private readonly FieldBackpackService $backpacks,
    ) {}

    /**
     * Erros de mapeamento: colunas obrigatórias sem mapa e colunas mapeadas que não existem no arquivo.
     *
     * @param  array<int, string|null>  $header
     * @param  array<string, string|null>  $columnMap  campo do ERP => coluna do arquivo
     * @return list<string>
     */
    public function mappingErrors(string $type, array $header, array $columnMap): array
    {
        if (! isset(self::TYPES[$type])) {
            return ['Tipo de importação inválido. Opções: '.implode(', ', array_keys(self::TYPES)).'.'];
        }

        $schema = ImportSchemaRegistry::fields($type);
        $errors = ImportSchemaRegistry::validateColumnMap($schema, $columnMap);
        $known = array_column($schema, 'key');
        $columns = array_map(fn ($column) => trim((string) $column), $header);

        foreach ($columnMap as $field => $column) {
            if (! in_array($field, $known, true)) {
                $errors[] = "Campo do ERP desconhecido: {$field}.";
            } elseif (filled($column) && ! in_array(trim((string) $column), $columns, true)) {
                $errors[] = "A coluna \"{$column}\" não existe no arquivo.";
            }
        }

        return $errors;
    }

    /**
     * Linhas já convertidas para o formato do cadastro, sem gravar (prévia da importação).
     *
     * @param  array<int, string|null>  $header
     * @param  iterable<int, array<int, string|null>>  $rows
     * @param  array<string, string|null>  $columnMap
     * @param  array{partner_flag?: string}  $options
     * @return array{rows: list<array<string, mixed>>, errors: list<string>}
     */
    public function preview(string $type, array $header, iterable $rows, array $columnMap, array $options = [], int $limit = 5): array
    {
        $preview = [];
        $errors = [];

        foreach ($this->dataRows($rows) as $line => $row) {
            $mapped = $this->mapper->mapRow($header, $row, $columnMap);
            $error = $this->rowError($type, $mapped);

            if ($error !== null) {
                $errors[] = "Linha {$line}: {$error}";
            } elseif (count($preview) < $limit && $type !== 'field_technicians') {
                $preview[] = $this->displayable($this->mapRow($type, $mapped, $options, resolvePartner: false));
            }
        }

        return ['rows' => $preview, 'errors' => $errors];
    }

    /**
     * @param  array<int, string|null>  $header
     * @param  iterable<int, array<int, string|null>>  $rows  linhas de dados (sem o cabeçalho)
     * @param  array<string, string|null>  $columnMap
     * @param  array{partner_flag?: string}  $options
     * @return array{rows: int, errors: list<string>}
     */
    public function import(string $type, array $header, iterable $rows, array $columnMap, array $options = []): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new InvalidArgumentException('Tipo de importação inválido.');
        }

        $imported = 0;
        $errors = [];

        foreach ($this->dataRows($rows) as $line => $row) {
            $mapped = $this->mapper->mapRow($header, $row, $columnMap);

            if (($error = $this->rowError($type, $mapped)) !== null) {
                $errors[] = "Linha {$line}: {$error}";

                continue;
            }

            try {
                match ($type) {
                    'partners' => $this->partners->create($this->mapRow($type, $mapped, $options)),
                    'products' => $this->products->create($this->mapRow($type, $mapped, $options)),
                    'financial_titles' => $this->titles->create($this->mapRow($type, $mapped, $options)),
                    'field_technicians' => $this->importFieldTechnician($mapped),
                };

                $imported++;
            } catch (\Throwable $exception) {
                $errors[] = "Linha {$line}: {$exception->getMessage()}";
            }
        }

        return ['rows' => $imported, 'errors' => $errors];
    }

    /**
     * Numera as linhas como na planilha (cabeçalho = linha 1) e pula linhas vazias.
     *
     * @param  iterable<int, array<int, string|null>>  $rows
     * @return \Generator<int, array<int, string|null>>
     */
    private function dataRows(iterable $rows): \Generator
    {
        $line = 1;

        foreach ($rows as $row) {
            $line++;

            if ($row === [null] || trim(implode('', array_map(fn ($value) => (string) $value, $row))) === '') {
                continue;
            }

            yield $line => $row;
        }
    }

    /**
     * @param  array<string, string>  $mapped
     */
    private function rowError(string $type, array $mapped): ?string
    {
        return match ($type) {
            'partners', 'products' => ($mapped['name'] ?? '') === '' ? 'nome obrigatório.' : null,
            'financial_titles' => ($mapped['description'] ?? '') === '' || ($mapped['amount'] ?? '') === '' || ($mapped['due_date'] ?? '') === ''
                ? 'descrição, valor e vencimento são obrigatórios.'
                : null,
            'field_technicians' => trim($mapped['partner_document'] ?? '') === '' ? 'CPF/CNPJ do funcionário é obrigatório.' : null,
            default => 'tipo de importação inválido.',
        };
    }

    /**
     * @param  array<string, string>  $mapped
     * @param  array{partner_flag?: string}  $options
     * @return array<string, mixed>
     */
    private function mapRow(string $type, array $mapped, array $options, bool $resolvePartner = true): array
    {
        return match ($type) {
            'partners' => $this->mapPartnerRow($mapped, $options),
            'products' => $this->mapProductRow($mapped),
            'financial_titles' => $this->mapFinancialTitleRow($mapped, $resolvePartner),
            default => $mapped,
        };
    }

    /**
     * @param  array<string, string>  $mapped
     * @param  array{partner_flag?: string}  $options
     * @return array<string, mixed>
     */
    private function mapPartnerRow(array $mapped, array $options): array
    {
        $type = strtolower($mapped['type'] ?? 'pj');
        $flag = in_array($options['partner_flag'] ?? null, self::PARTNER_FLAGS, true) ? $options['partner_flag'] : 'is_client';

        return [
            'type' => (in_array($type, ['pf', 'pj', 'foreign', 'simplified'], true)
                ? PartnerType::from($type)
                : PartnerType::Pj)->value,
            'name' => $mapped['name'] ?? '',
            'email' => $mapped['email'] ?? null,
            'document' => $mapped['document'] ?? null,
            'phone' => $mapped['phone'] ?? null,
            'status' => $mapped['status'] ?? 'active',
            $flag => true,
        ];
    }

    /**
     * @param  array<string, string>  $mapped
     * @return array<string, mixed>
     */
    private function mapProductRow(array $mapped): array
    {
        $controlMode = strtolower(str_replace([' ', '-'], '_', $mapped['control_mode'] ?? 'quantity_tracked'));
        $validModes = array_map(
            fn (ControlMode $mode) => $mode->value,
            array_filter(ControlMode::cases(), fn (ControlMode $mode) => $mode !== ControlMode::Service),
        );

        if (! in_array($controlMode, $validModes, true)) {
            $controlMode = ControlMode::QuantityTracked->value;
        }

        return [
            'name' => $mapped['name'] ?? '',
            'sku' => ($mapped['sku'] ?? '') !== '' ? $mapped['sku'] : null,
            'description' => ($mapped['description'] ?? '') !== '' ? $mapped['description'] : null,
            'control_mode' => $controlMode,
            'unit' => ($mapped['unit'] ?? '') !== '' ? $mapped['unit'] : 'UN',
            'sale_price' => $this->normalizeMoney($mapped['sale_price'] ?? null),
            'cost_price' => $this->normalizeMoney($mapped['cost_price'] ?? null),
            'gtin' => ($mapped['gtin'] ?? '') !== '' ? $mapped['gtin'] : null,
            'status' => ($mapped['status'] ?? '') !== '' ? $mapped['status'] : 'active',
            'is_service' => false,
            'tracks_stock' => in_array($controlMode, [ControlMode::Serialized->value, ControlMode::QuantityTracked->value], true),
        ];
    }

    /**
     * @param  array<string, string>  $mapped
     * @return array<string, mixed>
     */
    private function mapFinancialTitleRow(array $mapped, bool $resolvePartner = true): array
    {
        $type = strtolower($mapped['type'] ?? 'receivable');
        $data = [
            'type' => in_array($type, ['payable', 'pagar', 'a pagar'], true) ? FinancialTitleType::Payable : FinancialTitleType::Receivable,
            'status' => 'open',
            'description' => $mapped['description'] ?? '',
            'amount' => $this->normalizeMoney($mapped['amount'] ?? '0') ?? 0.0,
            'due_date' => $this->normalizeDate($mapped['due_date'] ?? ''),
            'issue_date' => $this->normalizeDate($mapped['issue_date'] ?? '') ?: now()->toDateString(),
        ];

        $partnerName = trim($mapped['partner'] ?? '');

        if ($partnerName !== '' && $resolvePartner) {
            $partner = Partner::query()
                ->whereNull('merged_into_id')
                ->where('name', $partnerName)
                ->first();

            if ($partner) {
                $data['partner_id'] = $partner->id;
            }
        } elseif ($partnerName !== '') {
            $data['partner'] = $partnerName;
        }

        return $data;
    }

    /**
     * @param  array<string, string>  $mapped
     */
    private function importFieldTechnician(array $mapped): void
    {
        $document = trim($mapped['partner_document'] ?? '');
        $partner = Partner::query()
            ->whereNull('merged_into_id')
            ->where('is_employee', true)
            ->get()
            ->first(fn (Partner $candidate) => BrazilianInputNormalizer::documentsMatch($candidate->document, $document));

        if (! $partner) {
            throw new InvalidArgumentException('funcionário não encontrado (cadastre o parceiro com papel colaborador).');
        }

        $licenseActive = $this->normalizeBoolean($mapped['license_active'] ?? '1', true);
        $existing = FieldTechnician::query()->where('partner_id', $partner->id)->first();

        if ($existing) {
            if ($licenseActive && ! $existing->license_active) {
                $this->licenses->assertCanActivateLicense();
            }

            $existing->update(['license_active' => $licenseActive, 'archived_at' => null]);

            return;
        }

        if ($licenseActive) {
            $this->licenses->assertCanActivateLicense();
        }

        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => $licenseActive,
        ]);
        $this->backpacks->ensureForTechnician($technician);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function displayable(array $row): array
    {
        return array_map(fn ($value) => $value instanceof \BackedEnum ? $value->value : $value, $row);
    }

    /**
     * Aceita "1234.56", "1234,56" e "1.234,56" (formato brasileiro).
     */
    public function normalizeMoney(?string $value): ?float
    {
        $value = preg_replace('/[^\d,.-]/', '', trim((string) $value)) ?? '';

        if ($value === '') {
            return null;
        }

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return (float) $value;
    }

    private function normalizeBoolean(?string $value, bool $default = false): bool
    {
        $value = strtolower(trim((string) $value));

        if ($value === '') {
            return $default;
        }

        return in_array($value, ['1', 'true', 'sim', 's', 'yes', 'y', 'ativo', 'active'], true);
    }

    private function normalizeDate(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $matches)) {
            return "{$matches[3]}-{$matches[2]}-{$matches[1]}";
        }

        return $value;
    }
}
