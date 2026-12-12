<?php

namespace App\Support\PrintLayouts;

use App\Enums\EntityType;
use App\Enums\PrintDocumentType;
use App\Services\CustomField\CustomFieldService;

final class PrintLayoutFieldCatalog
{
    /**
     * @param  list<array{key: string, label: string, group: string}>  $extra
     * @return list<array{key: string, label: string, group: string}>
     */
    public static function forType(PrintDocumentType $type, array $extra = []): array
    {
        $fields = array_merge(self::coreFields($type), match ($type) {
            PrintDocumentType::Invoice => self::invoiceFields(),
            PrintDocumentType::Receipt => self::receiptFields(),
            PrintDocumentType::Fiscal => self::fiscalFields(),
            PrintDocumentType::Boleto, PrintDocumentType::Carne => self::boletoFields(),
            PrintDocumentType::Quotation => self::quotationFields(),
            PrintDocumentType::Proposal => self::proposalFields(),
            PrintDocumentType::Rental => self::rentalFields(),
            PrintDocumentType::Sale => self::saleFields(),
            PrintDocumentType::PurchaseOrder => self::purchaseOrderFields(),
            PrintDocumentType::ServiceOrder => self::serviceOrderFields(),
            PrintDocumentType::Contract => self::contractFields(),
            PrintDocumentType::PdvReceipt => self::pdvReceiptFields(),
            PrintDocumentType::Shipment => self::shipmentFields(),
        }, $extra);

        return array_values($fields);
    }

    /**
     * @return list<string>
     */
    public static function allowedKeys(PrintDocumentType $type, array $extra = []): array
    {
        return array_column(self::forType($type, $extra), 'key');
    }

    /**
     * Campos extras cadastrados em Configurações → Campos personalizados.
     *
     * @return list<array{key: string, label: string, group: string}>
     */
    public static function customFieldsForType(PrintDocumentType $type, CustomFieldService $customFields): array
    {
        $map = match ($type) {
            PrintDocumentType::Invoice, PrintDocumentType::Receipt, PrintDocumentType::Boleto, PrintDocumentType::Carne => [
                ['entity' => EntityType::Partner, 'prefix' => 'parceiro.custom', 'group' => 'Parceiro (extras)'],
                ['entity' => EntityType::FinancialTitle, 'prefix' => 'titulo.custom', 'group' => 'Título (extras)'],
            ],
            PrintDocumentType::Fiscal => [
                ['entity' => EntityType::Partner, 'prefix' => 'parceiro.custom', 'group' => 'Parceiro (extras)'],
            ],
            PrintDocumentType::PurchaseOrder => [
                ['entity' => EntityType::Partner, 'prefix' => 'parceiro.custom', 'group' => 'Fornecedor (extras)'],
                ['entity' => EntityType::CommercialDocument, 'prefix' => 'documento.custom', 'group' => 'Documento (extras)'],
            ],
            default => [
                ['entity' => EntityType::Partner, 'prefix' => 'parceiro.custom', 'group' => 'Parceiro (extras)'],
                ['entity' => EntityType::CommercialDocument, 'prefix' => 'documento.custom', 'group' => 'Documento (extras)'],
            ],
        };

        $fields = [];

        foreach ($map as $meta) {
            foreach ($customFields->getDefinitions($meta['entity']) as $definition) {
                $fields[] = [
                    'key' => $meta['prefix'].'.'.$definition->key,
                    'label' => $definition->label ?: $definition->key,
                    'group' => $meta['group'],
                ];
            }
        }

        return $fields;
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public static function tableSourcesForType(PrintDocumentType $type): array
    {
        return match ($type) {
            PrintDocumentType::Invoice => [
                ['key' => 'items', 'label' => 'Tabela de itens'],
            ],
            PrintDocumentType::Receipt => [
                ['key' => 'settlements', 'label' => 'Tabela de baixas'],
            ],
            PrintDocumentType::PdvReceipt => [
                ['key' => 'items', 'label' => 'Tabela de itens'],
                ['key' => 'pagamentos', 'label' => 'Tabela de pagamentos'],
            ],
            PrintDocumentType::Fiscal => [
                ['key' => 'fiscal_items', 'label' => 'Itens fiscais'],
            ],
            PrintDocumentType::Boleto, PrintDocumentType::Carne => [
                ['key' => 'titles', 'label' => 'Tabela de títulos'],
            ],
            default => [
                ['key' => 'items', 'label' => 'Tabela de itens'],
            ],
        };
    }

    /**
     * @return array<string, list<array{key: string, label: string}>>
     */
    public static function tableCatalogForType(PrintDocumentType $type): array
    {
        $catalog = [];

        foreach (self::tableSourcesForType($type) as $source) {
            $catalog[$source['key']] = self::tableFields($source['key']);
        }

        return $catalog;
    }

    /**
     * @param  array<string, string>  $pairs
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function fields(string $group, array $pairs): array
    {
        $out = [];

        foreach ($pairs as $key => $label) {
            $out[] = ['key' => $key, 'label' => $label, 'group' => $group];
        }

        return $out;
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function coreFields(PrintDocumentType $type): array
    {
        return array_merge(
            self::fields('Empresa', [
                'empresa.nome' => 'Nome',
                'empresa.razao' => 'Razão social',
                'empresa.fantasia' => 'Nome fantasia',
                'empresa.documento' => 'CNPJ',
                'empresa.ie' => 'Inscrição estadual',
                'empresa.im' => 'Inscrição municipal',
                'empresa.email' => 'E-mail',
                'empresa.telefone' => 'Telefone',
                'empresa.endereco' => 'Endereço completo',
                'empresa.logradouro' => 'Logradouro',
                'empresa.numero' => 'Número',
                'empresa.complemento' => 'Complemento',
                'empresa.bairro' => 'Bairro',
                'empresa.cidade' => 'Cidade',
                'empresa.municipio' => 'Município',
                'empresa.uf' => 'UF',
                'empresa.cep' => 'CEP',
                'empresa.cnae' => 'CNAE',
                'empresa.logo' => 'Logo',
            ]),
            self::fields('Filial', [
                'filial.nome' => 'Nome',
                'filial.fantasia' => 'Nome fantasia',
                'filial.documento' => 'CNPJ',
                'filial.ie' => 'Inscrição estadual',
                'filial.im' => 'Inscrição municipal',
                'filial.email' => 'E-mail',
                'filial.telefone' => 'Telefone',
                'filial.endereco' => 'Endereço completo',
                'filial.logradouro' => 'Logradouro',
                'filial.numero' => 'Número',
                'filial.complemento' => 'Complemento',
                'filial.bairro' => 'Bairro',
                'filial.cidade' => 'Cidade',
                'filial.municipio' => 'Município',
                'filial.uf' => 'UF',
                'filial.cep' => 'CEP',
                'filial.cnae' => 'CNAE',
                'filial.logo' => 'Logo',
            ]),
            self::fields($type === PrintDocumentType::PurchaseOrder ? 'Fornecedor' : 'Parceiro', [
                'parceiro.nome' => 'Nome',
                'parceiro.razao' => 'Razão social',
                'parceiro.fantasia' => 'Nome fantasia',
                'parceiro.documento' => 'CPF / CNPJ',
                'parceiro.ie' => 'Inscrição estadual',
                'parceiro.im' => 'Inscrição municipal',
                'parceiro.rg' => 'RG / identidade',
                'parceiro.email' => 'E-mail',
                'parceiro.telefone' => 'Telefone',
                'parceiro.telefone2' => 'Telefone 2',
                'parceiro.whatsapp' => 'WhatsApp',
                'parceiro.website' => 'Website',
                'parceiro.endereco' => 'Endereço completo',
                'parceiro.logradouro' => 'Logradouro',
                'parceiro.numero' => 'Número',
                'parceiro.complemento' => 'Complemento',
                'parceiro.bairro' => 'Bairro',
                'parceiro.cidade' => 'Cidade',
                'parceiro.uf' => 'UF',
                'parceiro.cep' => 'CEP',
                'parceiro.observacoes' => 'Observações públicas',
            ]),
            self::fields('Data', [
                'data.hoje' => 'Hoje',
                'data.agora' => 'Data e hora',
                'data.extenso' => 'Data por extenso',
                'data.mes' => 'Mês atual',
                'data.ano' => 'Ano atual',
            ]),
            self::fields('Paginação', [
                'pagina' => 'Página atual',
                'paginas' => 'Total de páginas',
            ]),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function documentBasicFields(): array
    {
        return self::fields('Documento', [
            'documento.numero' => 'Número',
            'documento.emissao' => 'Emissão',
            'documento.observacoes' => 'Observações',
        ]);
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function titleFields(): array
    {
        return self::fields('Título', [
            'titulo.descricao' => 'Descrição',
            'titulo.numero' => 'Número',
            'titulo.uuid' => 'UUID',
            'titulo.tipo' => 'Tipo (receber/pagar)',
            'titulo.status' => 'Status',
            'titulo.valor' => 'Valor',
            'titulo.bruto' => 'Valor bruto',
            'titulo.retencao' => 'Retenção',
            'titulo.juros' => 'Juros',
            'titulo.desconto' => 'Desconto',
            'titulo.vencimento' => 'Vencimento',
            'titulo.emissao' => 'Emissão',
            'titulo.competencia' => 'Competência',
            'titulo.parcela' => 'Parcela',
            'titulo.parcelas' => 'Total de parcelas',
            'titulo.parcela_label' => 'Parcela (ex.: 1/3)',
            'titulo.pago' => 'Valor pago',
            'titulo.saldo' => 'Saldo',
            'titulo.centro_custo' => 'Centro de custo',
            'titulo.conta_contabil' => 'Conta contábil',
            'titulo.forma_pagamento' => 'Forma de pagamento',
            'titulo.observacoes' => 'Observações',
        ]);
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function invoiceFields(): array
    {
        return array_merge(self::documentBasicFields(), self::titleFields(), self::fields('Totais', [
            'totais.valor' => 'Valor do título',
            'totais.pago' => 'Valor pago',
            'totais.saldo' => 'Saldo',
            'totais.total' => 'Total',
        ]));
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function receiptFields(): array
    {
        return array_merge(self::documentBasicFields(), self::titleFields(), self::fields('Recibo', [
            'recibo.total_recebido' => 'Total recebido',
            'recibo.saldo_aberto' => 'Saldo em aberto',
            'recibo.data' => 'Data do recibo',
        ]), self::fields('Totais', [
            'totais.total' => 'Total',
        ]));
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function pdvReceiptFields(): array
    {
        return array_merge(
            self::commercialDocumentBase(),
            self::fields('PDV', [
                'pdv.caixa' => 'Caixa',
                'pdv.operador' => 'Operador',
                'pdv.rodape' => 'Rodapé do recibo',
                'pdv.nao_fiscal' => 'Aviso não fiscal',
            ]),
            self::commercialTotals(),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function fiscalFields(): array
    {
        return array_merge(self::documentBasicFields(), self::fields('Fiscal', [
            'fiscal.tipo' => 'Tipo (NF-e / NFS-e / NFC-e)',
            'fiscal.status' => 'Status',
            'fiscal.numero' => 'Número',
            'fiscal.serie' => 'Série',
            'fiscal.modelo' => 'Modelo',
            'fiscal.chave' => 'Chave de acesso',
            'fiscal.protocolo' => 'Protocolo',
            'fiscal.emissao' => 'Emissão',
            'fiscal.competencia' => 'Competência',
            'fiscal.vencimento' => 'Vencimento',
            'fiscal.autorizado_em' => 'Autorizado em',
        ]), self::fields('Totais', [
            'totais.subtotal' => 'Subtotal',
            'totais.impostos' => 'Impostos',
            'totais.bruto' => 'Valor bruto',
            'totais.retencao' => 'Retenção',
            'totais.liquido' => 'Valor líquido',
            'totais.total' => 'Total',
        ]));
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function boletoFields(): array
    {
        return array_merge(self::documentBasicFields(), self::titleFields(), self::fields('Boleto', [
            'boleto.nosso_numero' => 'Nosso número',
            'boleto.linha' => 'Linha digitável',
            'boleto.quantidade' => 'Quantidade de títulos',
        ]), self::fields('Totais', [
            'totais.total' => 'Total',
        ]));
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function offerFields(string $validityLabel): array
    {
        return array_merge(
            self::commercialDocumentBase(),
            self::fields('Documento', [
                'documento.validade' => $validityLabel,
                'documento.deposito' => 'Depósito',
                'documento.canal' => 'Canal de venda',
            ]),
            self::salespersonFields(),
            self::commercialTotals(),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function quotationFields(): array
    {
        return self::offerFields('Validade do orçamento');
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function proposalFields(): array
    {
        return self::offerFields('Validade da proposta');
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function saleFields(): array
    {
        return array_merge(
            self::commercialDocumentBase(),
            self::fields('Documento', [
                'documento.deposito' => 'Depósito',
                'documento.canal' => 'Canal de venda',
                'documento.pedido_compra' => 'Pedido de compra do cliente',
            ]),
            self::publicProcurementFields(),
            self::salespersonFields(),
            self::commercialTotals(),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function rentalFields(): array
    {
        return array_merge(
            self::commercialDocumentBase(),
            self::periodFields(),
            self::fields('Documento', [
                'documento.deposito' => 'Depósito',
                'documento.canal' => 'Canal de venda',
                'documento.pedido_compra' => 'Pedido de compra do cliente',
            ]),
            self::publicProcurementFields(),
            self::salespersonFields(),
            self::commercialTotals(),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function purchaseOrderFields(): array
    {
        return array_merge(
            self::commercialDocumentBase(),
            self::commercialTotals(),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function serviceOrderFields(): array
    {
        return array_merge(
            self::commercialDocumentBase(),
            self::fields('O.S.', [
                'os.prioridade' => 'Prioridade',
                'os.entrada' => 'Entrada',
                'os.saida' => 'Saída prevista',
                'os.tecnicos' => 'Técnicos',
                'os.equipamentos' => 'Equipamentos',
                'os.laudo' => 'Laudo',
            ]),
            self::fields('Totais', [
                'totais.subtotal' => 'Subtotal',
                'totais.mao_obra' => 'Mão de obra',
                'totais.pecas' => 'Peças',
                'totais.outros' => 'Outros',
                'totais.total' => 'Total',
            ]),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function contractFields(): array
    {
        return array_merge(
            self::commercialDocumentBase(),
            self::periodFields(),
            self::salespersonFields(),
            self::commercialTotals(),
            self::publicProcurementFields(),
            self::fields('Contrato', [
                'contrato.clausulas' => 'Cláusulas',
                'contrato.inicio' => 'Início',
                'contrato.fim' => 'Fim',
            ]),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function shipmentFields(): array
    {
        return array_merge(
            self::commercialDocumentBase(),
            self::fields('Documento', [
                'documento.deposito' => 'Depósito',
                'documento.previsto' => 'Data prevista',
            ]),
            self::fields('Locação', [
                'locacao.numero' => 'Número da locação',
                'locacao.inicio' => 'Início',
                'locacao.fim' => 'Fim',
            ]),
            self::fields('Transportadora', [
                'transportadora.nome' => 'Nome',
                'transportadora.documento' => 'Documento',
            ]),
        );
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function commercialDocumentBase(): array
    {
        return self::fields('Documento', [
            'documento.numero' => 'Número',
            'documento.status' => 'Status',
            'documento.emissao' => 'Emissão',
            'documento.observacoes' => 'Observações',
        ]);
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function salespersonFields(): array
    {
        return self::fields('Vendedor', [
            'vendedor.nome' => 'Nome',
            'vendedor.documento' => 'Documento',
            'vendedor.email' => 'E-mail',
            'vendedor.telefone' => 'Telefone',
        ]);
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function commercialTotals(): array
    {
        return self::fields('Totais', [
            'totais.subtotal' => 'Subtotal',
            'totais.desconto' => 'Desconto',
            'totais.frete' => 'Frete',
            'totais.total' => 'Total',
        ]);
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function periodFields(): array
    {
        return self::fields('Período', [
            'documento.inicio' => 'Início',
            'documento.fim' => 'Fim',
        ]);
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function publicProcurementFields(): array
    {
        return self::fields('Compra pública', [
            'documento.processo_publico' => 'Processo público',
            'documento.contrato_publico' => 'Contrato público',
            'documento.empenho' => 'Empenho',
        ]);
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public static function tableFields(string $dataSource): array
    {
        return match ($dataSource) {
            'settlements' => [
                ['key' => 'data', 'label' => 'Data'],
                ['key' => 'valor', 'label' => 'Valor'],
                ['key' => 'forma', 'label' => 'Forma'],
                ['key' => 'conta', 'label' => 'Conta'],
                ['key' => 'observacoes', 'label' => 'Observações'],
            ],
            'pagamentos' => [
                ['key' => 'forma', 'label' => 'Forma'],
                ['key' => 'valor', 'label' => 'Valor'],
            ],
            'fiscal_items' => [
                ['key' => 'descricao', 'label' => 'Descrição'],
                ['key' => 'quantidade', 'label' => 'Quantidade'],
                ['key' => 'valor_unitario', 'label' => 'Valor unitário'],
                ['key' => 'total', 'label' => 'Total'],
                ['key' => 'ncm', 'label' => 'NCM'],
                ['key' => 'cfop', 'label' => 'CFOP'],
                ['key' => 'unidade', 'label' => 'Unidade'],
            ],
            'titles' => [
                ['key' => 'descricao', 'label' => 'Descrição'],
                ['key' => 'numero', 'label' => 'Número'],
                ['key' => 'vencimento', 'label' => 'Vencimento'],
                ['key' => 'valor', 'label' => 'Valor'],
                ['key' => 'saldo', 'label' => 'Saldo'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'parcela', 'label' => 'Parcela'],
            ],
            default => [
                ['key' => 'codigo', 'label' => 'Código'],
                ['key' => 'descricao', 'label' => 'Descrição'],
                ['key' => 'destino', 'label' => 'Destino'],
                ['key' => 'unidade', 'label' => 'Unidade'],
                ['key' => 'quantidade', 'label' => 'Quantidade'],
                ['key' => 'serie', 'label' => 'Série / tag'],
                ['key' => 'valor_unitario', 'label' => 'Valor unitário'],
                ['key' => 'desconto', 'label' => 'Desconto'],
                ['key' => 'total', 'label' => 'Total'],
            ],
        };
    }
}
