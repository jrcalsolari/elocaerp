<?php

namespace App\Support\Tql;

class PartnerTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>, relation?: string}>
     */
    public static function definitions(): array
    {
        return array_merge(
            [
                'name' => ['column' => 'name', 'kind' => 'text'],
                'legal_name' => ['column' => 'legal_name', 'kind' => 'text'],
                'trade_name' => ['column' => 'trade_name', 'kind' => 'text'],
                'type' => [
                    'column' => 'type',
                    'kind' => 'select',
                    'values' => [
                        ['id' => 'pf', 'name' => 'Pessoa física'],
                        ['id' => 'pj', 'name' => 'Pessoa jurídica'],
                    ],
                ],
                'document' => ['column' => 'document', 'kind' => 'text'],
                'email' => ['column' => 'email', 'kind' => 'text'],
                'phone' => ['column' => 'phone', 'kind' => 'text'],
                'whatsapp' => ['column' => 'whatsapp', 'kind' => 'text'],
                'website' => ['column' => 'website', 'kind' => 'text'],
                'state_registration' => ['column' => 'state_registration', 'kind' => 'text'],
                'credit_limit' => ['column' => 'credit_limit', 'kind' => 'number'],
                'is_client' => ['column' => 'is_client', 'kind' => 'bool'],
                'is_lead' => ['column' => 'is_lead', 'kind' => 'bool'],
                'is_supplier' => ['column' => 'is_supplier', 'kind' => 'bool'],
                'is_carrier' => ['column' => 'is_carrier', 'kind' => 'bool'],
                'is_employee' => ['column' => 'is_employee', 'kind' => 'bool'],
                'is_representative' => ['column' => 'is_representative', 'kind' => 'bool'],
                'partner_origin' => ['column' => 'partner_origin_id', 'kind' => 'relation'],
                'partner_classification' => ['column' => 'partner_classification_id', 'kind' => 'relation'],
                'status' => [
                    'column' => 'status',
                    'kind' => 'select',
                    'values' => [
                        ['id' => 'active', 'name' => 'Ativo'],
                        ['id' => 'inactive', 'name' => 'Inativo'],
                    ],
                ],
                'birth_date' => ['column' => 'birth_date', 'kind' => 'date'],
                'created_at' => ['column' => 'created_at', 'kind' => 'date'],
                'endereco' => ['column' => 'id', 'kind' => 'relation'],
                'contato' => ['column' => 'id', 'kind' => 'relation'],
                'contaCorrente' => ['column' => 'id', 'kind' => 'relation'],
            ],
            self::hasOneTextFields('endereco', 'endereco', [
                'type' => 'type',
                'zip_code' => 'zip_code',
                'street' => 'street',
                'number' => 'number',
                'complement' => 'complement',
                'neighborhood' => 'neighborhood',
                'city' => 'city',
                'state' => 'state',
                'country' => 'country',
            ]),
            self::hasOneTextFields('contato', 'contato', [
                'name' => 'name',
                'role' => 'role',
                'email' => 'email',
                'phone' => 'phone',
                'whatsapp' => 'whatsapp',
            ]),
            self::hasOneTextFields('conta_corrente', 'contaCorrente', [
                'bank_code' => 'bank_code',
                'bank_name' => 'bank_name',
                'agency' => 'agency',
                'account_number' => 'account_number',
                'account_type' => 'account_type',
                'pix_key' => 'pix_key',
            ]),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return array_merge(
            [
                'name' => 'Nome',
                'legal_name' => 'Razão social',
                'trade_name' => 'Nome fantasia',
                'type' => 'Tipo',
                'document' => 'Documento',
                'email' => 'E-mail',
                'phone' => 'Telefone',
                'whatsapp' => 'WhatsApp',
                'website' => 'Site',
                'state_registration' => 'Inscrição estadual',
                'credit_limit' => 'Limite de crédito',
                'is_client' => 'Cliente',
                'is_lead' => 'Lead',
                'is_supplier' => 'Fornecedor',
                'is_carrier' => 'Transportadora',
                'is_employee' => 'Colaborador',
                'is_representative' => 'Representante',
                'partner_origin' => 'Origem',
                'partner_classification' => 'Classificação',
                'status' => 'Situação',
                'birth_date' => 'Nascimento',
                'created_at' => 'Cadastrado em',
                'endereco' => 'Endereço principal',
                'contato' => 'Contato principal',
                'contaCorrente' => 'Conta bancária principal',
            ],
            self::hasOneTextLabels('endereco', 'Endereço', [
                'type' => 'tipo',
                'zip_code' => 'CEP',
                'street' => 'logradouro',
                'number' => 'número',
                'complement' => 'complemento',
                'neighborhood' => 'bairro',
                'city' => 'cidade',
                'state' => 'UF',
                'country' => 'país',
            ]),
            self::hasOneTextLabels('contato', 'Contato', [
                'name' => 'nome',
                'role' => 'função',
                'email' => 'e-mail',
                'phone' => 'telefone',
                'whatsapp' => 'WhatsApp',
            ]),
            self::hasOneTextLabels('conta_corrente', 'Conta', [
                'bank_code' => 'código banco',
                'bank_name' => 'banco',
                'agency' => 'agência',
                'account_number' => 'número',
                'account_type' => 'tipo',
                'pix_key' => 'PIX',
            ]),
        );
    }

    /**
     * @param  array<string, string>  $columns
     * @return array<string, array{kind: string, relation: string, column: string}>
     */
    private static function hasOneTextFields(string $prefix, string $relation, array $columns): array
    {
        $fields = [];

        foreach ($columns as $column) {
            $fields["{$prefix}_{$column}"] = [
                'kind' => 'has_one_text',
                'relation' => $relation,
                'column' => $column,
            ];
        }

        return $fields;
    }

    /**
     * @param  array<string, string>  $columns
     * @return array<string, string>
     */
    private static function hasOneTextLabels(string $prefix, string $groupLabel, array $columns): array
    {
        $labels = [];

        foreach ($columns as $column => $label) {
            $labels["{$prefix}_{$column}"] = "{$groupLabel} — {$label}";
        }

        return $labels;
    }
}
