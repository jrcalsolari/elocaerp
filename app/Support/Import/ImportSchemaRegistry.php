<?php

namespace App\Support\Import;

final class ImportSchemaRegistry
{
    /**
     * @return array<int, array{key: string, label: string, required: bool, aliases?: array<int, string>}>
     */
    public static function fields(string $type): array
    {
        return match ($type) {
            'partners' => self::partnerFields(),
            'products' => self::productFields(),
            'financial_titles' => self::financialTitleFields(),
            'field_technicians' => self::fieldTechnicianFields(),
            default => [],
        };
    }

    /**
     * @return array<int, array{key: string, label: string, required: bool, aliases?: array<int, string>}>
     */
    private static function fieldTechnicianFields(): array
    {
        return [
            ['key' => 'partner_document', 'label' => 'CPF/CNPJ do funcionário', 'required' => true, 'aliases' => ['document', 'cpf', 'cnpj']],
            ['key' => 'license_active', 'label' => 'Licença ativa (1/0)', 'required' => false, 'aliases' => ['license', 'licenca']],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, required: bool, aliases?: array<int, string>}>
     */
    private static function partnerFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nome', 'required' => true, 'aliases' => ['name', 'nome', 'razao_social', 'razao social']],
            ['key' => 'email', 'label' => 'E-mail', 'required' => false, 'aliases' => ['email', 'e-mail', 'mail']],
            ['key' => 'document', 'label' => 'Documento (CPF/CNPJ)', 'required' => false, 'aliases' => ['document', 'documento', 'cpf', 'cnpj', 'cpf_cnpj']],
            ['key' => 'type', 'label' => 'Tipo (PF/PJ)', 'required' => false, 'aliases' => ['type', 'tipo', 'tipo_pessoa']],
            ['key' => 'phone', 'label' => 'Telefone', 'required' => false, 'aliases' => ['phone', 'telefone', 'fone', 'celular']],
            ['key' => 'status', 'label' => 'Situação', 'required' => false, 'aliases' => ['status', 'situacao', 'ativo']],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, required: bool, aliases?: array<int, string>}>
     */
    private static function financialTitleFields(): array
    {
        return [
            ['key' => 'description', 'label' => 'Descrição', 'required' => true, 'aliases' => ['description', 'descricao', 'desc', 'historico', 'memo', 'titulo']],
            ['key' => 'amount', 'label' => 'Valor', 'required' => true, 'aliases' => ['amount', 'valor', 'value', 'total', 'vlr']],
            ['key' => 'due_date', 'label' => 'Vencimento', 'required' => true, 'aliases' => ['due_date', 'vencimento', 'data_vencimento', 'data vencimento', 'dt_vencimento']],
            ['key' => 'type', 'label' => 'Tipo (receber / pagar)', 'required' => false, 'aliases' => ['type', 'tipo', 'tipo_titulo', 'receber', 'pagar', 'receivable', 'payable']],
            ['key' => 'issue_date', 'label' => 'Emissão', 'required' => false, 'aliases' => ['issue_date', 'emissao', 'data_emissao', 'data emissao']],
            ['key' => 'partner', 'label' => 'Parceiro (nome)', 'required' => false, 'aliases' => ['partner', 'parceiro', 'cliente', 'entidade']],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, required: bool, aliases?: array<int, string>}>
     */
    private static function productFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nome', 'required' => true, 'aliases' => ['name', 'nome', 'descricao', 'description', 'produto']],
            ['key' => 'sku', 'label' => 'SKU', 'required' => false, 'aliases' => ['sku', 'codigo', 'codigo_produto', 'referencia']],
            ['key' => 'description', 'label' => 'Descrição', 'required' => false, 'aliases' => ['description', 'descricao_completa', 'detalhes']],
            ['key' => 'control_mode', 'label' => 'Modo de controle', 'required' => false, 'aliases' => ['control_mode', 'modo_controle', 'controle']],
            ['key' => 'unit', 'label' => 'Unidade', 'required' => false, 'aliases' => ['unit', 'unidade', 'um']],
            ['key' => 'sale_price', 'label' => 'Preço de venda', 'required' => false, 'aliases' => ['sale_price', 'preco_venda', 'preco', 'valor_venda']],
            ['key' => 'cost_price', 'label' => 'Preço de custo', 'required' => false, 'aliases' => ['cost_price', 'preco_custo', 'custo']],
            ['key' => 'gtin', 'label' => 'GTIN/EAN', 'required' => false, 'aliases' => ['gtin', 'ean', 'codigo_barras', 'barcode']],
            ['key' => 'status', 'label' => 'Situação', 'required' => false, 'aliases' => ['status', 'situacao', 'ativo']],
        ];
    }

    /**
     * @param  array<int, array{key: string, label: string, required: bool}>  $schema
     * @param  array<string, string|null>  $columnMap
     * @return list<string>
     */
    public static function validateColumnMap(array $schema, array $columnMap): array
    {
        $errors = [];

        foreach ($schema as $field) {
            if (($field['required'] ?? false) && empty($columnMap[$field['key']])) {
                $errors[] = "Mapeie a coluna obrigatória: {$field['label']}.";
            }
        }

        return $errors;
    }
}
