<?php

namespace App\Ai\Catalog;

use App\Models\AddressType;
use App\Models\PartnerAddress;
use App\Models\PartnerBankAccount;
use App\Models\PartnerContact;

/**
 * Schema das coleções relacionadas ao parceiro (endereços, contatos, contas).
 * Fonte única para o agente montar payloads de create/update.
 */
final class PartnerRelationCatalog
{
    /**
     * Aliases aceitos pelo backend — persistem como nome canônico (coluna type).
     *
     * @return array<string, list<string>>
     */
    public static function addressTypeAliases(): array
    {
        return [
            'Principal' => ['primary', 'principal', 'main'],
            'Cobrança' => ['billing', 'cobranca', 'cobrança'],
            'Entrega' => ['delivery', 'entrega'],
            'Correspondência' => ['mailing', 'correspondencia', 'correspondência'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'obrigatorio' => 'Consulte este bloco (ou section=all) ANTES de montar payload de CreatePartnerTool/UpdatePartnerTool. '
                .'Nunca invente type de endereço, estrutura de arrays ou nomes de campos.',
            'collections' => [
                'addresses' => $this->addressesGuide(),
                'contacts' => $this->contactsGuide(),
                'bank_accounts' => $this->bankAccountsGuide(),
            ],
            'payload_examples' => $this->payloadExamples(),
            'update_behavior' => [
                'partial_update' => 'UpdatePartnerTool mescla coleções — envie só itens novos/alterados; demais endereços/contas são preservados',
                'addresses_merge_key' => 'type — um endereço por type; novo item com mesmo type substitui o anterior',
                'contacts_merge' => 'contatos informados são acrescentados à lista existente (não substituem todos)',
                'bank_accounts_merge' => 'contas informadas são acrescentadas à lista existente',
            ],
            'normalizacao_backend' => [
                'document' => 'CPF/CNPJ só dígitos — máscara opcional no payload',
                'zip_code' => 'CEP só dígitos (8) — máscara opcional',
                'phone' => 'Telefone só dígitos — máscara opcional',
                'address_type' => 'Aliases (billing, principal…) viram nome canônico (Cobrança, Principal…)',
            ],
        ];
    }

    /**
     * Tipos de endereço ativos no tenant + aliases.
     *
     * @return array<int, array<string, mixed>>
     */
    public function addressTypes(): array
    {
        $fromDb = AddressType::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['name', 'is_primary'])
            ->map(fn (AddressType $type) => [
                'name' => $type->name,
                'is_primary' => (bool) $type->is_primary,
                'aliases' => self::addressTypeAliases()[$type->name] ?? [],
                'use_when' => $this->addressTypeUseWhen($type->name),
            ])
            ->values()
            ->all();

        if ($fromDb !== []) {
            return $fromDb;
        }

        return collect(config('gestaohub.default_address_types', ['Principal']))
            ->map(fn (string $name, int $index) => [
                'name' => $name,
                'is_primary' => $index === 0,
                'aliases' => self::addressTypeAliases()[$name] ?? [],
                'use_when' => $this->addressTypeUseWhen($name),
            ])
            ->values()
            ->all();
    }

    /**
     * Enriquece o campo type dentro de addresses no catálogo de campos.
     *
     * @param  array<string, mixed>  $addressTypeField
     * @return array<string, mixed>
     */
    public function enrichAddressTypeField(array $addressTypeField): array
    {
        $types = $this->addressTypes();
        $enumValues = [];

        foreach ($types as $type) {
            $enumValues[$type['name']] = $type['use_when'] ?? $type['name'];
        }

        $addressTypeField['kind'] = 'enum';
        $addressTypeField['type'] = 'enum';
        $addressTypeField['enum_values'] = $enumValues;
        $addressTypeField['aliases_map'] = self::addressTypeAliases();
        $addressTypeField['persist_as'] = 'Nome canônico da coluna type (ex.: Cobrança, não billing)';
        $addressTypeField['note'] = 'is_primary=true marca endereço principal; type=Principal também indica sede/cadastro';

        return $addressTypeField;
    }

    /**
     * @return array<string, mixed>
     */
    private function addressesGuide(): array
    {
        return [
            'key' => 'addresses',
            'label' => 'Endereços',
            'table' => (new PartnerAddress)->getTable(),
            'cardinality' => 'hasMany',
            'aliases' => ['enderecos', 'endereco'],
            'address_types' => $this->addressTypes(),
            'fields' => [
                $this->field('type', 'Tipo do endereço', ['tipo'], 'enum — use address_types[].name'),
                $this->field('zip_code', 'CEP', ['cep'], 'string — 8 dígitos; LookupCepTool se faltar logradouro'),
                $this->field('street', 'Logradouro', ['rua', 'logradouro'], 'string'),
                $this->field('number', 'Número', ['numero', 'nº'], 'string'),
                $this->field('complement', 'Complemento', ['complemento'], 'string'),
                $this->field('neighborhood', 'Bairro', ['bairro'], 'string'),
                $this->field('city', 'Cidade', ['cidade', 'municipio'], 'string'),
                $this->field('state', 'UF', ['uf', 'estado'], 'string — 2 letras'),
                $this->field('ibge_code', 'Código IBGE', ['ibge'], 'string — preenchido pelo ViaCEP (também na consulta CNPJ, via CEP do endereço)'),
                $this->field('country', 'País', ['pais'], 'string — padrão BR'),
                $this->field('is_primary', 'Endereço principal', ['principal'], 'boolean — apenas um true por parceiro'),
            ],
            'rules' => [
                'Principal = endereço sede/cadastro (is_primary true ou type Principal)',
                'Cobrança = faturamento/cobrança — NÃO confundir com Principal',
                'Entrega = logística/envio',
                'Correspondência = correspondência/mailing',
                'Update parcial: informe só o endereço novo — LookupCepTool(cep) antes se faltar street/city/state',
                'type persiste como nome do catálogo (ex.: Cobrança), não billing',
            ],
            'conventions' => [
                'cadastro_por_cnpj' => 'Convenção do produto (não regra de código): LookupCnpjTool retorna address da sede — '
                    .'em cadastros por CNPJ, costuma ser type Principal + is_primary true. '
                    .'Endereços extras pedidos pelo usuário (ex.: cobrança em outro CEP) entram como items distintos em addresses[]. '
                    .'Interprete a intenção: se pedir cobrança adicional, inclua Principal da ReceitaWS e Cobrança do CEP; '
                    .'se pedir explicitamente outro endereço principal ou nenhum endereço da Receita, adapte.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contactsGuide(): array
    {
        return [
            'key' => 'contacts',
            'label' => 'Contatos',
            'table' => (new PartnerContact)->getTable(),
            'cardinality' => 'hasMany',
            'aliases' => ['contatos', 'contato'],
            'fields' => [
                $this->field('name', 'Nome', ['nome'], 'string — obrigatório se informar contato'),
                $this->field('role', 'Função / cargo', ['funcao', 'cargo'], 'string'),
                $this->field('email', 'E-mail', ['email'], 'email'),
                $this->field('phone', 'Telefone', ['telefone'], 'string — só dígitos'),
                $this->field('whatsapp', 'WhatsApp', ['zap'], 'string — só dígitos'),
                $this->field('whatsapp_country_code', 'DDI WhatsApp', ['ddi'], 'string'),
                $this->field('is_primary', 'Contato principal', ['principal'], 'boolean — apenas um true'),
            ],
            'rules' => [
                'Apenas um contato is_primary=true',
                'Telefones normalizados no backend (sem máscara)',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bankAccountsGuide(): array
    {
        return [
            'key' => 'bank_accounts',
            'label' => 'Contas bancárias',
            'table' => (new PartnerBankAccount)->getTable(),
            'cardinality' => 'hasMany',
            'aliases' => ['contas', 'banco', 'conta bancaria'],
            'fields' => [
                $this->field('bank_code', 'Código banco', ['codigo banco'], 'string'),
                $this->field('bank_name', 'Nome do banco', ['banco'], 'string'),
                $this->field('agency', 'Agência', ['agencia'], 'string'),
                $this->field('account_number', 'Número da conta', ['conta'], 'string'),
                $this->field('account_type', 'Tipo', ['tipo conta'], 'enum: checking=Corrente, savings=Poupança'),
                $this->field('pix_key', 'Chave PIX', ['pix'], 'string'),
                $this->field('is_primary', 'Conta principal', ['principal'], 'boolean'),
            ],
            'rules' => [
                'Apenas uma conta is_primary=true',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadExamples(): array
    {
        $primary = AddressType::primaryName();

        return [
            'create_com_endereco_principal' => [
                'when' => 'Cadastro novo com sede',
                'payload' => [
                    'addresses' => [[
                        'type' => $primary,
                        'is_primary' => true,
                        'zip_code' => '01310100',
                        'street' => 'Av Paulista',
                        'number' => '1000',
                        'neighborhood' => 'Bela Vista',
                        'city' => 'São Paulo',
                        'state' => 'SP',
                        'country' => 'BR',
                    ]],
                ],
            ],
            'create_por_cnpj_com_endereco_extra' => [
                'when' => 'Exemplo comum — cadastro por CNPJ + endereço adicional (ex.: cobrança). Adaptar à intenção do usuário.',
                'steps' => [
                    'LookupCnpjTool(cnpj)',
                    'LookupCepTool(cep) — se houver CEP extra',
                    'CreatePartnerTool(payload com addresses[] contendo Principal da ReceitaWS + tipos extras pedidos)',
                ],
                'payload' => [
                    'type' => 'pj',
                    'legal_name' => '(LookupCnpjTool)',
                    'document' => '(LookupCnpjTool)',
                    'addresses' => [
                        [
                            'type' => $primary,
                            'is_primary' => true,
                            'zip_code' => '(LookupCnpjTool.address)',
                            'street' => '(LookupCnpjTool.address)',
                            'number' => '(LookupCnpjTool.address)',
                            'city' => '(LookupCnpjTool.address)',
                            'state' => '(LookupCnpjTool.address)',
                            'country' => 'BR',
                        ],
                        [
                            'type' => 'Cobrança',
                            'zip_code' => '09195110',
                            'number' => '111',
                            'street' => '(LookupCepTool)',
                            'neighborhood' => '(LookupCepTool)',
                            'city' => '(LookupCepTool)',
                            'state' => '(LookupCepTool)',
                        ],
                    ],
                ],
            ],
            'update_endereco_cobranca' => [
                'when' => 'Adicionar/alterar cobrança em parceiro existente',
                'steps' => [
                    'LookupCepTool(cep)',
                    'UpdatePartnerTool(partner_id=UUID, payload={addresses:[...]})',
                ],
                'payload' => [
                    'addresses' => [[
                        'type' => 'Cobrança',
                        'zip_code' => '09195110',
                        'number' => '111',
                        'street' => '(LookupCepTool)',
                        'neighborhood' => '(LookupCepTool)',
                        'city' => '(LookupCepTool)',
                        'state' => '(LookupCepTool)',
                    ]],
                ],
            ],
            'update_limite_credito' => [
                'when' => 'Alterar só limite — sem addresses',
                'payload' => ['credit_limit' => 30000],
            ],
        ];
    }

    private function addressTypeUseWhen(string $name): string
    {
        return match ($name) {
            'Principal' => 'Sede/cadastro — endereço principal do parceiro',
            'Cobrança' => 'Faturamento e cobrança — quando usuário pedir endereço de cobrança',
            'Entrega' => 'Entrega/logística de equipamentos ou mercadorias',
            'Correspondência' => 'Correspondência e mailing',
            default => $name,
        };
    }

    /**
     * @param  list<string>  $aliases
     * @return array<string, mixed>
     */
    private function field(string $key, string $label, array $aliases, string $description): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'aliases' => $aliases,
            'description' => $description,
        ];
    }
}
