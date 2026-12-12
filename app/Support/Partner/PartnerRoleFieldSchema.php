<?php

namespace App\Support\Partner;

use App\Enums\PartnerRoleKind;
use Illuminate\Validation\Rule;

final class PartnerRoleFieldSchema
{
    /** @var array<string, array<string, mixed>> */
    private const SCHEMAS = [
        'leads' => [
            'allowedTypes' => ['pf', 'pj'],
            'defaultType' => 'pj',
            'tabs' => ['dados', 'contatos', 'enderecos', 'observacoes', 'extras'],
            'fields' => [
                'type', 'status', 'legal_name', 'trade_name', 'partner_origin_id', 'partner_classification_id',
                'email', 'phone', 'whatsapp', 'website',
                'public_notes', 'internal_notes', 'contacts', 'addresses', 'custom_fields',
            ],
            'required' => ['legal_name'],
        ],
        'clients' => [
            'allowedTypes' => ['pf', 'pj', 'foreign'],
            'defaultType' => 'pj',
            'tabs' => [
                'dados', 'contatos', 'enderecos', 'financeiro', 'fiscal', 'foto', 'anexos', 'observacoes', 'extras',
                'orcamentos', 'negociacoes', 'propostas', 'locacoes', 'vendas', 'chamados', 'os', 'titulos', 'notas',
                'faturamento', 'envios', 'retornos', 'vistorias', 'manutencoes',
            ],
            'createTabs' => ['dados', 'contatos', 'enderecos'],
            'fields' => ['*'],
            'required' => ['legal_name'],
        ],
        'suppliers' => [
            'allowedTypes' => ['pf', 'pj'],
            'defaultType' => 'pj',
            'tabs' => [
                'dados', 'contatos', 'enderecos', 'financeiro', 'observacoes', 'extras',
                'compras', 'cotacoes', 'titulos', 'notas', 'produtos', 'bens',
            ],
            'createTabs' => ['dados', 'contatos', 'enderecos'],
            'fields' => [
                'type', 'status', 'legal_name', 'trade_name',
                'document', 'identity_document', 'birth_date', 'icms_taxpayer_type',
                'state_registration', 'municipal_registration',
                'email', 'phone', 'whatsapp', 'phone_2', 'website',
                'bank_accounts', 'public_notes', 'internal_notes',
                'contacts', 'addresses', 'custom_fields',
            ],
            'required' => ['legal_name'],
        ],
        'carriers' => [
            'allowedTypes' => ['pf', 'pj'],
            'defaultType' => 'pj',
            'tabs' => ['dados', 'contatos', 'enderecos', 'financeiro', 'observacoes', 'extras', 'envios', 'retornos', 'notas'],
            'fields' => [
                'type', 'status', 'legal_name', 'trade_name',
                'document', 'identity_document', 'birth_date', 'icms_taxpayer_type',
                'state_registration', 'municipal_registration',
                'email', 'phone', 'whatsapp', 'phone_2', 'website',
                'bank_accounts', 'public_notes', 'internal_notes',
                'contacts', 'addresses', 'custom_fields',
            ],
            'required' => ['legal_name', 'phone'],
        ],
        'employees' => [
            'allowedTypes' => ['pf'],
            'defaultType' => 'pf',
            'tabs' => ['dados', 'contatos', 'enderecos', 'observacoes', 'extras', 'field_tecnico'],
            'fields' => [
                'status', 'legal_name', 'document', 'identity_document', 'birth_date',
                'email', 'phone', 'whatsapp',
                'public_notes', 'internal_notes',
                'contacts', 'addresses', 'custom_fields',
            ],
            'required' => ['legal_name', 'document'],
        ],
        'representatives' => [
            'allowedTypes' => ['pf', 'pj'],
            'defaultType' => 'pf',
            'tabs' => ['dados', 'contatos', 'enderecos', 'financeiro', 'observacoes', 'extras', 'vendas_vendedor', 'locacoes_vendedor'],
            'fields' => [
                'type', 'status', 'legal_name', 'trade_name',
                'document', 'foreign_document', 'identity_document', 'birth_date',
                'icms_taxpayer_type', 'state_registration', 'municipal_registration',
                'email', 'phone', 'whatsapp', 'website',
                'commercial_responsible_id', 'bank_accounts',
                'partner_origin_id', 'partner_classification_id',
                'public_notes', 'internal_notes',
                'contacts', 'addresses', 'custom_fields',
            ],
            'required' => ['legal_name'],
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    public static function for(PartnerRoleKind $role): array
    {
        $schema = self::SCHEMAS[$role->value];

        return [
            'allowedTypes' => $schema['allowedTypes'],
            'defaultType' => $schema['defaultType'],
            'tabs' => $schema['tabs'],
            'createTabs' => $schema['createTabs'] ?? null,
            'fields' => $schema['fields'],
            'required' => $schema['required'],
        ];
    }

    /**
     * Abas do formulário no create (progressive disclosure). Edit usa `tabs`.
     *
     * @return list<string>|null
     */
    public static function createTabs(PartnerRoleKind $role): ?array
    {
        return self::SCHEMAS[$role->value]['createTabs'] ?? null;
    }

    public static function showsField(PartnerRoleKind $role, string $field): bool
    {
        $fields = self::SCHEMAS[$role->value]['fields'];

        if ($fields === ['*']) {
            return true;
        }

        return in_array($field, $fields, true);
    }

    /**
     * @return array<string, mixed>
     */
    public static function validationRules(PartnerRoleKind $role): array
    {
        $schema = self::SCHEMAS[$role->value];
        $rules = [];

        foreach ($schema['required'] as $field) {
            $rules[$field] = match ($field) {
                'legal_name' => ['required', 'string', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
                'phone' => ['required', 'string', 'max:20'],
                'document' => ['required', 'string', 'max:20'],
                default => ['required'],
            };
        }

        $rules = array_merge($rules, match ($role) {
            PartnerRoleKind::Client => [
                'document' => ['required_unless:type,foreign', 'nullable', 'string', 'max:20'],
                'foreign_document' => ['required_if:type,foreign', 'nullable', 'string', 'max:50'],
            ],
            PartnerRoleKind::Supplier => [
                'document' => ['required_if:type,pj', 'nullable', 'string', 'max:20'],
            ],
            PartnerRoleKind::Carrier => [
                'phone' => ['required', 'string', 'max:20'],
                'document' => ['required_if:type,pj', 'nullable', 'string', 'max:20'],
            ],
            PartnerRoleKind::Employee => [
                'type' => ['required', Rule::in(['pf'])],
                'document' => ['required', 'string', 'max:20'],
            ],
            PartnerRoleKind::Representative => [
                'document' => ['required_unless:type,foreign', 'nullable', 'string', 'max:20'],
            ],
            PartnerRoleKind::Lead => [
                'document' => ['prohibited'],
                'foreign_document' => ['prohibited'],
                'identity_document' => ['prohibited'],
                'state_registration' => ['prohibited'],
                'municipal_registration' => ['prohibited'],
                'icms_taxpayer_type' => ['prohibited'],
                'credit_limit' => ['prohibited'],
                'commercial_responsible_id' => ['prohibited'],
            ],
            default => [],
        });

        if (count($schema['allowedTypes']) === 1) {
            $rules['type'] = ['required', 'in:'.$schema['allowedTypes'][0]];
        } else {
            $rules['type'] = ['required', 'in:'.implode(',', $schema['allowedTypes'])];
        }

        return self::prohibitHiddenFields($role, $rules);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private static function prohibitHiddenFields(PartnerRoleKind $role, array $rules): array
    {
        if (self::SCHEMAS[$role->value]['fields'] === ['*']) {
            return $rules;
        }

        $allFields = [
            'legal_name', 'trade_name', 'document', 'foreign_document', 'identity_document', 'birth_date',
            'icms_taxpayer_type', 'state_registration', 'municipal_registration',
            'partner_origin_id', 'partner_classification_id', 'phone_2', 'website',
            'credit_limit', 'allow_credit_exceed', 'commercial_responsible_id',
            'bank_accounts', 'internal_notes',
        ];

        foreach ($allFields as $field) {
            if (! self::showsField($role, $field) && ! isset($rules[$field])) {
                $rules[$field] = ['prohibited'];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function validationMessages(PartnerRoleKind $role): array
    {
        return match ($role) {
            PartnerRoleKind::Lead => [
                'document.prohibited' => 'Documento fiscal não se aplica a leads — qualifique o cadastro ao converter em cliente.',
            ],
            PartnerRoleKind::Employee => [
                'document.required' => 'Informe o CPF do funcionário.',
                'type.in' => 'Funcionário deve ser pessoa física.',
            ],
            PartnerRoleKind::Carrier => [
                'phone.required' => 'Informe o telefone da transportadora.',
            ],
            PartnerRoleKind::Client => [
                'document.required_unless' => 'Informe o CPF ou CNPJ do cliente.',
                'foreign_document.required_if' => 'Informe o documento estrangeiro do cliente.',
            ],
            PartnerRoleKind::Supplier => [
                'document.required_if' => 'Informe o CNPJ do fornecedor pessoa jurídica.',
            ],
            default => [],
        };
    }
}
