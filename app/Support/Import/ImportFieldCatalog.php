<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Ai\Support\ErpDataQuery\ErpDataQueryCatalog;
use App\Services\CustomField\CustomFieldService;
use App\Services\Status\StatusDefinitionService;
use App\Support\Schema\ColumnCommentParser;
use App\Support\Validation\RuleSetInspector;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Todos os campos que o de/para oferece para um cadastro:
 *
 * - "main": campos aceitos pela tela (FormRequest), validados pela mesma regra;
 * - "relation": chaves estrangeiras (físicas ou "FK lógica" do comentário), resolvidas por ID ou por nome;
 * - "custom": campos personalizados do cadastro;
 * - "other": demais colunas da tabela, gravadas direto no registro depois da gravação da tela.
 *
 * Rótulos e ajuda vêm do FormRequest e do comentário da coluna (COLUMN_COMMENT).
 *
 * @phpstan-type ImportField array{
 *     key: string, label: string, description: ?string, type: string, group: string, required: bool,
 *     essential: bool, nullable: bool, max: ?int, options: list<array{value: string, label: string}>,
 *     reference: ?array{table: string, column: string, display: string, entity: ?string, entity_label: ?string},
 *     aliases: list<string>, source: string
 * }
 */
final class ImportFieldCatalog
{
    /** Colunas de controle que nunca são importadas. */
    private const SYSTEM_COLUMNS = [
        'id', 'uuid', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by', 'deleted_by',
        'merged_into_id', 'custom_fields', 'password', 'remember_token', 'tenant_id',
    ];

    /** Sinônimos frequentes em planilhas brasileiras, por nome de coluna. */
    private const SYNONYMS = [
        'name' => ['nome', 'razao social', 'razão social', 'nome completo', 'descricao', 'titulo'],
        'trade_name' => ['nome fantasia', 'fantasia', 'apelido'],
        'legal_name' => ['razao social', 'razão social'],
        'document' => ['cpf', 'cnpj', 'cpf/cnpj', 'cpf cnpj', 'documento', 'doc'],
        'email' => ['e-mail', 'email', 'correio eletronico'],
        'phone' => ['telefone', 'fone', 'tel'],
        'whatsapp' => ['whatsapp', 'whats', 'zap', 'celular'],
        'code' => ['codigo', 'código', 'cod', 'cód'],
        'sku' => ['sku', 'codigo', 'código', 'referencia', 'referência', 'cod produto'],
        'gtin' => ['ean', 'gtin', 'codigo de barras', 'código de barras'],
        'description' => ['descricao', 'descrição', 'historico', 'histórico', 'observacao'],
        'notes' => ['observacoes', 'observações', 'obs', 'notas'],
        'active' => ['ativo', 'ativa', 'situacao ativa'],
        'status' => ['situacao', 'situação', 'status'],
        'sale_price' => ['preco', 'preço', 'preco de venda', 'preço de venda', 'valor'],
        'cost_price' => ['custo', 'preco de custo', 'preço de custo'],
        'amount' => ['valor', 'valor total', 'montante'],
        'due_date' => ['vencimento', 'data de vencimento', 'dt vencimento'],
        'issue_date' => ['emissao', 'emissão', 'data de emissao', 'competencia'],
        'unit' => ['unidade', 'un', 'und'],
        'ncm_id' => ['ncm'],
        'category_id' => ['categoria'],
        'branch_id' => ['filial', 'loja', 'unidade'],
        'partner_id' => ['parceiro', 'cliente', 'fornecedor', 'favorecido'],
        'birth_date' => ['nascimento', 'data de nascimento'],
        'state_registration' => ['inscricao estadual', 'inscrição estadual', 'ie'],
        'municipal_registration' => ['inscricao municipal', 'inscrição municipal', 'im'],
    ];

    /** Rótulos para colunas comuns quando a tela não declara um. */
    private const LABELS = [
        'is_field_technician' => 'Técnico de campo', 'field_technician.license_active' => 'Licença do app de campo ativa',
        'name' => 'Nome', 'description' => 'Descrição', 'code' => 'Código', 'active' => 'Ativo', 'status' => 'Situação',
        'type' => 'Tipo', 'notes' => 'Observações', 'legal_name' => 'Razão social', 'trade_name' => 'Nome fantasia',
        'document' => 'CPF/CNPJ', 'email' => 'E-mail', 'phone' => 'Telefone', 'phone_2' => 'Telefone 2', 'whatsapp' => 'WhatsApp',
        'website' => 'Site', 'birth_date' => 'Data de nascimento', 'credit_limit' => 'Limite de crédito',
        'allow_credit_exceed' => 'Permite exceder o limite de crédito', 'internal_notes' => 'Observações internas',
        'public_notes' => 'Observações públicas', 'state_registration' => 'Inscrição estadual',
        'municipal_registration' => 'Inscrição municipal', 'identity_document' => 'RG', 'foreign_document' => 'Documento estrangeiro',
        'sku' => 'SKU', 'gtin' => 'Código de barras (GTIN/EAN)', 'unit' => 'Unidade', 'sale_price' => 'Preço de venda',
        'cost_price' => 'Preço de custo', 'amount' => 'Valor', 'due_date' => 'Vencimento', 'issue_date' => 'Emissão',
        'branch_id' => 'Filial', 'partner_id' => 'Parceiro', 'category_id' => 'Categoria', 'ncm_id' => 'NCM',
        'parent_id' => 'Pai', 'warehouse_id' => 'Depósito', 'cost_center_id' => 'Centro de custo',
        'chart_of_account_id' => 'Plano de contas', 'payment_method_id' => 'Forma de pagamento',
        'financial_account_id' => 'Conta financeira', 'commercial_responsible_id' => 'Responsável comercial',
        'icms_taxpayer_type' => 'Contribuinte de ICMS', 'ind_final' => 'Consumidor final', 'withholds_iss' => 'Retém ISS',
        'legal_nature_code' => 'Natureza jurídica', 'legal_nature_label' => 'Descrição da natureza jurídica',
        'is_ibscbs_taxpayer' => 'Contribuinte de IBS/CBS', 'tp_ente_gov' => 'Tipo de ente governamental',
        'record_origin' => 'Origem do registro', 'sort_order' => 'Ordem', 'is_primary' => 'Principal',
        'origin' => 'Origem da mercadoria', 'default_tax_group_id' => 'Grupo tributário', 'tax_group_id' => 'Grupo tributário',
    ];

    /** @var array<string, list<array<string, mixed>>> */
    private array $cache = [];

    public function __construct(
        private readonly ImportableEntityRegistry $registry,
        private readonly ErpDataQueryCatalog $schema,
        private readonly CustomFieldService $customFields,
        private readonly StatusDefinitionService $statuses,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function fields(ImportableEntity $entity): array
    {
        return $this->cache[$entity->key()] ??= $this->build($entity);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function keyed(ImportableEntity $entity): array
    {
        $keyed = [];

        foreach ($this->fields($entity) as $field) {
            $keyed[$field['key']] = $field;
        }

        return $keyed;
    }

    /**
     * Colunas que identificam um registro existente (modo "criar e atualizar" / "só atualizar").
     *
     * @return list<array{key: string, label: string}>
     */
    public function matchKeys(ImportableEntity $entity): array
    {
        $fields = $this->keyed($entity);
        $candidates = ['id' => 'ID do registro'];

        foreach (array_keys((array) config('schema_uniques.'.$entity->table(), [])) as $unique) {
            if (str_contains($unique, ',')) {
                $unique = Str::afterLast($unique, ',');
            }

            $source = preg_replace('/_(digits|key)$/', '', $unique) ?? $unique;
            $source = $source === 'document' || isset($fields[$source]) ? $source : $unique;

            if (isset($fields[$source])) {
                $candidates[$source] = $fields[$source]['label'];
            }
        }

        foreach (['code', 'sku', 'document', $entity->displayColumn()] as $column) {
            if (isset($fields[$column]) && ! isset($candidates[$column])) {
                $candidates[$column] = $fields[$column]['label'];
            }
        }

        return array_map(
            fn (string $key, string $label) => ['key' => $key, 'label' => $label],
            array_keys($candidates),
            array_values($candidates),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function build(ImportableEntity $entity): array
    {
        $table = $entity->table();
        $columns = [];

        foreach (Schema::getColumns($table) as $column) {
            $columns[(string) $column['name']] = $column;
        }

        $references = [];

        foreach ($this->schema->foreignKeys($table) as $edge) {
            if ($edge['table'] !== 'status_definitions') {
                $references[$edge['column']] ??= $edge;
            }
        }

        $hidden = array_flip([...$entity->hiddenFields(), ...array_keys($entity->forcedValues()), ...self::SYSTEM_COLUMNS]);
        $essential = array_flip($entity->essentialFields());
        $attributes = $entity->attributeLabels();
        $fields = [];

        foreach ($entity->rules() as $name => $ruleSet) {
            $name = (string) $name;

            if (str_contains($name, '*') || substr_count($name, '.') > 1 || str_starts_with($name, '_') || isset($hidden[$name]) || isset($hidden[Str::before($name, '.')])) {
                continue;
            }

            $rules = RuleSetInspector::inspect($ruleSet);

            if (in_array('array', $rules['flags'], true)) {
                continue;
            }

            $column = $columns[$name] ?? null;
            $reference = $references[$name] ?? ($rules['reference'] !== null && $rules['reference']['table'] !== 'status_definitions'
                ? ['column' => $name, 'table' => $rules['reference']['table'], 'foreign_column' => $rules['reference']['column']]
                : null);

            $fields[$name] = $this->describe(
                entity: $entity,
                name: $name,
                column: $column,
                rules: $rules,
                attribute: $attributes[$name] ?? null,
                reference: $reference,
                group: $reference !== null ? 'relation' : 'main',
                essential: isset($essential[$name]),
                source: 'request',
            );
        }

        foreach ($columns as $name => $column) {
            if (isset($fields[$name]) || isset($hidden[$name]) || $this->isSystemColumn($name, $column)) {
                continue;
            }

            $reference = $references[$name] ?? null;

            $fields[$name] = $this->describe(
                entity: $entity,
                name: $name,
                column: $column,
                rules: ['flags' => [], 'options' => [], 'reference' => null, 'max' => null],
                attribute: $attributes[$name] ?? null,
                reference: $reference,
                group: $reference !== null ? 'relation' : 'other',
                essential: false,
                source: 'column',
            );
        }

        foreach ($this->customFieldFields($entity) as $field) {
            $fields[$field['key']] = $field;
        }

        $fields['id'] = [
            'key' => 'id',
            'label' => 'ID do registro',
            'description' => 'Identificador (UUID) de um registro existente; usado só para localizar o registro na atualização',
            'type' => 'string',
            'group' => 'other',
            'required' => false,
            'essential' => false,
            'nullable' => true,
            'max' => 36,
            'options' => [],
            'reference' => null,
            'aliases' => ['id', 'uuid', 'iddoregistro', 'identificador'],
            'source' => 'match',
        ];

        $groupOrder = ['main' => 0, 'relation' => 1, 'custom' => 2, 'other' => 3];
        $list = array_values($fields);

        usort($list, fn (array $a, array $b) => [$groupOrder[$a['group']], ! $a['required'], ! $a['essential'], $a['label']]
            <=> [$groupOrder[$b['group']], ! $b['required'], ! $b['essential'], $b['label']]);

        return $list;
    }

    /**
     * @param  array<string, mixed>|null  $column
     * @param  array{flags: list<string>, options: list<string>, reference: mixed, max: ?int}  $rules
     * @param  array{column: string, table: string, foreign_column: string}|null  $reference
     * @return array<string, mixed>
     */
    private function describe(
        ImportableEntity $entity,
        string $name,
        ?array $column,
        array $rules,
        ?string $attribute,
        ?array $reference,
        string $group,
        bool $essential,
        string $source,
    ): array {
        $parsed = ColumnCommentParser::parse($column['comment'] ?? null);
        $flags = $rules['flags'];
        $options = array_map(fn (string $value) => ['value' => $value, 'label' => $parsed['enum_values'][$value] ?? $value], $rules['options']);

        if ($options === [] && $parsed['enum_values'] !== []) {
            $options = array_map(
                fn (string $value, string $label) => ['value' => $value, 'label' => $label],
                array_map('strval', array_keys($parsed['enum_values'])),
                array_values($parsed['enum_values']),
            );
        }

        if ($name === 'status' && $entity->statusEntity() !== null) {
            $options = array_map(
                fn (array $option) => ['value' => (string) $option['value'], 'label' => (string) $option['label']],
                $this->statuses->optionsFor($entity->statusEntity()),
            );
        }

        $type = match (true) {
            $reference !== null => 'reference',
            $options !== [] => 'enum',
            default => $this->type($flags, $column, $name),
        };

        $referenceInfo = $reference !== null ? $this->referenceInfo($reference) : null;
        $label = $attribute === null && ! isset(self::LABELS[$name]) && ($referenceInfo['entity_label'] ?? null) !== null
            ? Str::ucfirst((string) $referenceInfo['entity_label'])
            : $this->label($name, $attribute, $parsed['purpose']);
        $inferred = in_array($name, $entity->inferredFields(), true);
        $max = $rules['max'] ?? $this->columnLength($column);

        return [
            'key' => $name,
            'label' => $label,
            'description' => $inferred
                ? 'Preenchido automaticamente quando a coluna não vier no arquivo.'
                : ($parsed['purpose'] !== '' ? $parsed['purpose'] : null),
            'type' => $type,
            'group' => $group,
            'required' => in_array('required', $flags, true) && ! $inferred,
            'essential' => $essential,
            'nullable' => $column === null ? ! in_array('required', $flags, true) : (bool) $column['nullable'],
            'max' => in_array($type, ['string', 'text'], true) ? $max : null,
            'options' => $options,
            'reference' => $referenceInfo,
            'aliases' => $this->aliases($name, $label),
            'source' => $source,
        ];
    }

    /**
     * @param  array{column: string, table: string, foreign_column: string}  $reference
     * @return array{table: string, column: string, display: string, entity: ?string, entity_label: ?string}
     */
    private function referenceInfo(array $reference): array
    {
        $target = $this->registry->forReference($reference['table'], $reference['column']);

        return [
            'table' => $reference['table'],
            'column' => $reference['foreign_column'],
            'display' => $target?->displayColumn() ?? $this->guessDisplayColumn($reference['table']),
            'entity' => $target?->key(),
            'entity_label' => $target?->singular(),
        ];
    }

    private function guessDisplayColumn(string $table): string
    {
        if (! Schema::hasTable($table)) {
            return 'name';
        }

        $columns = array_column(Schema::getColumns($table), 'name');

        foreach (['name', 'description', 'title', 'label', 'legal_name', 'trade_name', 'code'] as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        return 'id';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function customFieldFields(ImportableEntity $entity): array
    {
        $type = $entity->customFieldEntity();

        if ($type === null) {
            return [];
        }

        $fields = [];

        foreach ($this->customFields->getDefinitions($type) as $definition) {
            $options = [];

            foreach ((array) ($definition->options ?? []) as $value => $option) {
                $optionValue = is_array($option) ? (string) ($option['value'] ?? $value) : (string) $option;
                $optionLabel = is_array($option) ? (string) ($option['label'] ?? $optionValue) : (string) $option;
                $options[] = ['value' => $optionValue, 'label' => $optionLabel];
            }

            $rules = RuleSetInspector::inspect($definition->rules ?? []);
            $fieldType = (string) ($definition->type ?? 'text');

            $fields[] = [
                'key' => 'custom_fields.'.$definition->key,
                'label' => (string) $definition->label,
                'description' => 'Campo personalizado',
                'type' => match (true) {
                    $options !== [] => 'enum',
                    in_array($fieldType, ['number', 'decimal', 'currency', 'money'], true) => 'number',
                    in_array($fieldType, ['integer', 'int'], true) => 'integer',
                    in_array($fieldType, ['boolean', 'checkbox', 'toggle'], true) => 'boolean',
                    $fieldType === 'date' => 'date',
                    in_array($fieldType, ['datetime', 'date_time'], true) => 'datetime',
                    default => 'string',
                },
                'group' => 'custom',
                'required' => in_array('required', $rules['flags'], true),
                'essential' => false,
                'nullable' => true,
                'max' => null,
                'options' => $options,
                'reference' => null,
                'aliases' => $this->aliases((string) $definition->key, (string) $definition->label),
                'source' => 'custom',
            ];
        }

        return $fields;
    }

    /**
     * @param  list<string>  $flags
     * @param  array<string, mixed>|null  $column
     */
    private function type(array $flags, ?array $column, string $name): string
    {
        $dbType = Str::lower((string) ($column['type_name'] ?? ''));
        $fullType = Str::lower((string) ($column['type'] ?? ''));

        return match (true) {
            in_array('boolean', $flags, true) || $fullType === 'tinyint(1)' || $dbType === 'boolean' => 'boolean',
            in_array('integer', $flags, true) || in_array($dbType, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint'], true) => 'integer',
            in_array('numeric', $flags, true) || in_array($dbType, ['decimal', 'float', 'double', 'numeric', 'real'], true) => 'number',
            in_array($dbType, ['datetime', 'timestamp'], true) => 'datetime',
            in_array('date', $flags, true) || $dbType === 'date' => 'date',
            in_array('email', $flags, true) => 'email',
            in_array($dbType, ['text', 'mediumtext', 'longtext'], true) => 'text',
            default => 'string',
        };
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function isSystemColumn(string $name, array $column): bool
    {
        $dbType = Str::lower((string) ($column['type_name'] ?? ''));

        return in_array($name, self::SYSTEM_COLUMNS, true)
            || preg_match('/_(digits|key|hash|token|secret)$/', $name) === 1
            || in_array($dbType, ['json', 'blob', 'longblob', 'binary', 'varbinary'], true)
            || ($column['generation'] ?? null) !== null
            || (bool) ($column['auto_increment'] ?? false);
    }

    /**
     * @param  array<string, mixed>|null  $column
     */
    private function columnLength(?array $column): ?int
    {
        return preg_match('/^(?:var)?char\((\d+)\)$/i', (string) ($column['type'] ?? ''), $match) ? (int) $match[1] : null;
    }

    private function label(string $name, ?string $attribute, string $purpose): string
    {
        if (filled($attribute)) {
            return Str::ucfirst((string) $attribute);
        }

        if (isset(self::LABELS[$name])) {
            return self::LABELS[$name];
        }

        $clause = trim((string) (preg_split('/\s*[.,;:(—]\s*|\s+-\s+/u', $purpose)[0] ?? ''));

        if ($clause !== '' && mb_strlen($clause) <= 48) {
            return Str::ucfirst($clause);
        }

        return Str::ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $name) ?? $name));
    }

    /**
     * Formas normalizadas pelas quais uma coluna do arquivo pode se referir ao campo.
     *
     * @return list<string>
     */
    private function aliases(string $name, string $label): array
    {
        $base = preg_replace('/^custom_fields\./', '', $name) ?? $name;
        $aliases = [
            ImportValueNormalizer::token($base),
            ImportValueNormalizer::token(preg_replace('/_id$/', '', $base) ?? $base),
            ImportValueNormalizer::token($label),
        ];

        foreach (self::SYNONYMS[$base] ?? [] as $synonym) {
            $aliases[] = ImportValueNormalizer::token($synonym);
        }

        return array_values(array_unique(array_filter($aliases)));
    }
}
