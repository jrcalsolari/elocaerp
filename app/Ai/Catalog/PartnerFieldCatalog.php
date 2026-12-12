<?php

namespace App\Ai\Catalog;

use App\Enums\EntityType;
use App\Enums\PartnerRoleKind;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\User;
use App\Services\CustomField\CustomFieldService;
use App\Services\Status\StatusService;
use App\Support\Partner\PartnerRoleFieldSchema;

final class PartnerFieldCatalog
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function build(?PartnerRoleKind $role = null): array
    {
        $schema = $role ? PartnerRoleFieldSchema::for($role) : null;
        $validationRules = $role ? PartnerRoleFieldSchema::validationRules($role) : [];
        $fields = [];

        foreach (self::baseDefinitions() as $definition) {
            $key = $definition['key'];

            if ($schema !== null && ! $this->isVisibleForRole($schema, $key)) {
                continue;
            }

            if ($key === 'addresses' && isset($definition['children'])) {
                $definition['children'] = $this->enrichAddressChildren($definition['children']);
            }

            $definition['required'] = $this->resolveRequired($key, $schema, $validationRules);
            $definition['visible'] = true;

            if ($role) {
                $definition['visible_for_roles'] = [$role->value];
            }

            $fields[] = $definition;
        }

        foreach ($this->customFieldDefinitions() as $definition) {
            if ($schema !== null && ! PartnerRoleFieldSchema::showsField($role, 'custom_fields')) {
                if ($schema['fields'] !== ['*'] && ! in_array('custom_fields', $schema['fields'], true)) {
                    continue;
                }
            }

            $fields[] = $definition;
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    public function lookupOptions(): array
    {
        return [
            'partner_origins' => PartnerOrigin::query()->where('active', true)->orderBy('name')->get(['id', 'name'])->all(),
            'partner_classifications' => PartnerClassification::query()->where('active', true)->orderBy('name')->get(['id', 'name'])->all(),
            'commercial_responsibles' => User::query()->orderBy('name')->get(['id', 'name'])->all(),
            'statuses' => app(StatusService::class)->getDefinitions(EntityType::Partner),
        ];
    }

    public function toPrompt(?PartnerRoleKind $role = null): string
    {
        $fields = $this->build($role);
        $lookups = $this->lookupOptions();
        $roleLabel = $role?->labelSingular() ?? 'Parceiro';

        return json_encode([
            'role' => $role?->value,
            'role_label' => $roleLabel,
            'fields' => $fields,
            'lookups' => $lookups,
            'notes' => [
                'Resolve relações por nome via tool resolve_lookups — nunca peça UUID ao usuário.',
                'Dados cadastrais oficiais vêm de lookup_cnpj (ReceitaWS), não invente.',
                'Mutations exigem confirmação do usuário.',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}';
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<int, array<string, mixed>>
     */
    private function enrichAddressChildren(array $children): array
    {
        $catalog = app(PartnerRelationCatalog::class);

        return array_map(function (array $child) use ($catalog) {
            if (($child['key'] ?? null) === 'type') {
                return $catalog->enrichAddressTypeField($child);
            }

            return $child;
        }, $children);
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function isVisibleForRole(array $schema, string $key): bool
    {
        if ($schema['fields'] === ['*']) {
            return true;
        }

        if (in_array($key, $schema['fields'], true)) {
            return true;
        }

        if (str_contains($key, '.')) {
            [$collection] = explode('.', $key, 2);

            return in_array($collection, $schema['fields'], true);
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $schema
     * @param  array<string, mixed>  $validationRules
     */
    private function resolveRequired(string $key, ?array $schema, array $validationRules): string
    {
        if (isset($validationRules[$key])) {
            $rules = $validationRules[$key];

            if (is_array($rules) && in_array('prohibited', $rules, true)) {
                return 'prohibited';
            }

            if (is_array($rules) && in_array('required', $rules, true)) {
                return 'always';
            }

            foreach ($rules as $rule) {
                if (is_string($rule) && str_starts_with($rule, 'required_')) {
                    return 'conditional:'.match ($rule) {
                        'required_if:type,pj' => 'obrigatório se PJ',
                        'required_if:type,foreign' => 'obrigatório se estrangeiro',
                        'required_unless:type,foreign' => 'obrigatório exceto estrangeiro',
                        default => $rule,
                    };
                }
            }
        }

        if ($schema && in_array($key, $schema['required'] ?? [], true)) {
            return 'always';
        }

        return 'optional';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function baseDefinitions(): array
    {
        return [
            self::scalar('type', 'Tipo', ['tipo'], 'enum', ['pf' => 'Pessoa física', 'pj' => 'Pessoa jurídica', 'foreign' => 'Estrangeiro']),
            self::scalar('status', 'Situação', ['situacao'], 'enum'),
            self::scalar('document', 'CPF/CNPJ', ['cpf', 'cnpj', 'documento'], 'text'),
            self::scalar('foreign_document', 'Documento estrangeiro', ['doc estrangeiro'], 'text'),
            self::scalar('identity_document', 'RG', ['rg'], 'text'),
            self::scalar('birth_date', 'Data de nascimento', ['nascimento', 'aniversario'], 'date'),
            self::scalar('legal_name', 'Razão social', ['razao social', 'nome legal'], 'text'),
            self::scalar('trade_name', 'Nome fantasia', ['fantasia', 'nome comercial'], 'text'),
            self::scalar('name', 'Nome exibição', ['nome'], 'text'),
            self::scalar('email', 'E-mail', ['email'], 'email'),
            self::scalar('phone', 'Telefone', ['telefone', 'fone'], 'text'),
            self::scalar('phone_2', 'Telefone 2', ['telefone 2'], 'text'),
            self::scalar('whatsapp', 'WhatsApp', ['whatsapp', 'zap'], 'text'),
            self::scalar('website', 'Site', ['website', 'site'], 'text'),
            self::belongsTo('partner_origin_id', 'Origem / canal', ['origem', 'canal'], 'partner_origins'),
            self::belongsTo('partner_classification_id', 'Classificação', ['classificacao'], 'partner_classifications'),
            self::belongsTo('commercial_responsible_id', 'Vendedor responsável', ['vendedor', 'responsavel comercial'], 'users'),
            self::scalar('credit_limit', 'Limite de crédito', ['limite', 'limite de credito'], 'number'),
            self::scalar('allow_credit_exceed', 'Permitir exceder limite', ['exceder limite'], 'boolean'),
            self::scalar('state_registration', 'Inscrição estadual', ['ie', 'inscricao estadual'], 'text'),
            self::scalar('municipal_registration', 'Inscrição municipal', ['im', 'inscricao municipal'], 'text'),
            self::scalar('icms_taxpayer_type', 'Contribuinte ICMS', ['icms'], 'enum', [
                'contribuinte' => 'Contribuinte',
                'isento' => 'Isento',
                'nao_contribuinte' => 'Não contribuinte',
            ]),
            self::scalar('ind_ie_dest', 'Indicador IE destinatário', ['ind ie dest'], 'enum', [
                '1' => 'Contribuinte ICMS',
                '2' => 'Isento',
                '9' => 'Não contribuinte',
            ]),
            self::scalar('is_simples_nacional', 'Simples Nacional', ['simples'], 'boolean'),
            self::scalar('withholds_iss', 'Retém ISS', ['iss'], 'boolean'),
            self::scalar('ind_final', 'Consumidor final', ['consumidor final'], 'boolean'),
            self::scalar('legal_nature_code', 'Natureza jurídica (código)', ['codigo natureza'], 'text'),
            self::scalar('legal_nature_label', 'Descrição natureza jurídica', ['natureza juridica'], 'text'),
            self::scalar('tp_ente_gov', 'Ente governamental', ['ente gov'], 'enum'),
            self::scalar('is_public_law', 'Administração pública', ['publico'], 'boolean'),
            self::scalar('is_public_company', 'Empresa pública', ['empresa publica'], 'boolean'),
            self::scalar('nif', 'NIF (exterior)', ['nif'], 'text'),
            self::scalar('suframa', 'SUFRAMA', ['suframa'], 'text'),
            self::scalar('public_notes', 'Observações públicas', ['obs publica'], 'text'),
            self::scalar('internal_notes', 'Observações internas', ['obs interna'], 'text'),
            self::hasMany('contacts', 'Contatos', ['contatos'], [
                self::scalar('name', 'Nome', ['nome'], 'text'),
                self::scalar('role', 'Função / tipo', ['funcao'], 'text'),
                self::scalar('email', 'E-mail', ['email'], 'email'),
                self::scalar('phone', 'Telefone', ['telefone'], 'text'),
                self::scalar('whatsapp', 'WhatsApp', ['whatsapp'], 'text'),
                self::scalar('is_primary', 'Contato principal', ['principal'], 'boolean'),
            ]),
            self::hasMany('addresses', 'Endereços', ['enderecos'], [
                self::scalar('type', 'Tipo', ['tipo'], 'text'),
                self::scalar('zip_code', 'CEP', ['cep'], 'text'),
                self::scalar('street', 'Logradouro', ['rua', 'logradouro'], 'text'),
                self::scalar('number', 'Número', ['numero'], 'text'),
                self::scalar('complement', 'Complemento', ['complemento'], 'text'),
                self::scalar('neighborhood', 'Bairro', ['bairro'], 'text'),
                self::scalar('city', 'Cidade', ['cidade'], 'text'),
                self::scalar('state', 'UF', ['uf', 'estado'], 'text'),
                self::scalar('country', 'País', ['pais'], 'text'),
                self::scalar('is_primary', 'Endereço principal', ['principal'], 'boolean'),
            ]),
            self::hasMany('bank_accounts', 'Contas bancárias', ['contas', 'banco'], [
                self::scalar('bank_code', 'Código banco', ['codigo banco'], 'text'),
                self::scalar('bank_name', 'Nome do banco', ['banco'], 'text'),
                self::scalar('agency', 'Agência', ['agencia'], 'text'),
                self::scalar('account_number', 'Conta', ['conta'], 'text'),
                self::scalar('account_type', 'Tipo conta', ['tipo conta'], 'enum', [
                    'checking' => 'Corrente',
                    'savings' => 'Poupança',
                ]),
                self::scalar('pix_key', 'Chave PIX', ['pix'], 'text'),
                self::scalar('is_primary', 'Conta principal', ['principal'], 'boolean'),
            ]),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function customFieldDefinitions(): array
    {
        return app(CustomFieldService::class)
            ->getDefinitions(EntityType::Partner)
            ->map(fn ($definition) => [
                'key' => 'custom_fields.'.$definition->key,
                'label' => $definition->label,
                'aliases' => [$definition->label, $definition->key],
                'kind' => 'custom',
                'type' => $definition->type,
                'required' => in_array('required', $definition->rules ?? [], true) ? 'always' : 'optional',
                'enum_values' => $definition->options ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, string>|null  $enumValues
     * @return array<string, mixed>
     */
    private static function scalar(string $key, string $label, array $aliases, string $type, ?array $enumValues = null): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'aliases' => $aliases,
            'kind' => $enumValues ? 'enum' : 'scalar',
            'type' => $type,
            'required' => 'optional',
            'enum_values' => $enumValues,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function belongsTo(string $key, string $label, array $aliases, string $relation): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'aliases' => $aliases,
            'kind' => 'belongsTo',
            'relation' => $relation,
            'resolve_by' => 'name',
            'required' => 'optional',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private static function hasMany(string $key, string $label, array $aliases, array $children): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'aliases' => $aliases,
            'kind' => 'hasMany',
            'children' => $children,
            'required' => 'optional',
        ];
    }

    public function labelForKey(string $key): string
    {
        foreach ($this->build(null) as $field) {
            if ($field['key'] === $key) {
                return (string) $field['label'];
            }
        }

        if (str_starts_with($key, 'custom_fields.')) {
            return str_replace('custom_fields.', '', $key);
        }

        return $key;
    }
}
