<?php

namespace App\Services\PrintLayouts;

use App\Enums\PrintDocumentType;

class PrintLayoutSampleFactory
{
    /**
     * @return array<string, mixed>
     */
    public function forType(PrintDocumentType $type): array
    {
        $today = now()->format('d/m/Y');
        $org = [
            'nome' => 'Gestão Hub Demo Ltda',
            'razao' => 'Gestão Hub Demo Ltda',
            'fantasia' => 'Gestão Hub',
            'documento' => '12.345.678/0001-99',
            'ie' => '10.20.0.4',
            'im' => '123456',
            'email' => 'contato@gestaohub.test',
            'telefone' => '(11) 3000-0000',
            'endereco' => 'Av. Paulista, 1000, Bela Vista, São Paulo, SP, 01310-100',
            'logradouro' => 'Av. Paulista',
            'numero' => '1000',
            'complemento' => 'Conj. 101',
            'bairro' => 'Bela Vista',
            'cidade' => 'São Paulo',
            'municipio' => 'São Paulo',
            'uf' => 'SP',
            'cep' => '01310-100',
            'cnae' => '7732-2/01',
            'logo' => '',
        ];

        $base = [
            'empresa' => $org,
            'filial' => [...$org, 'nome' => 'Matriz São Paulo', 'fantasia' => 'Matriz'],
            'parceiro' => [
                'nome' => 'Cliente Exemplo S/A',
                'razao' => 'Cliente Exemplo S/A',
                'fantasia' => 'Exemplo',
                'documento' => '98.765.432/0001-11',
                'ie' => '10.0.1.3',
                'im' => '654321',
                'rg' => '12.345.678-9',
                'email' => 'financeiro@cliente.test',
                'telefone' => '(19) 3300-0000',
                'telefone2' => '(19) 3300-0001',
                'whatsapp' => '(19) 99999-0000',
                'website' => 'https://cliente.test',
                'endereco' => 'Rua das Flores, 50, Centro, Campinas, SP, 13010-000',
                'logradouro' => 'Rua das Flores',
                'numero' => '50',
                'complemento' => 'Sala 2',
                'bairro' => 'Centro',
                'cidade' => 'Campinas',
                'uf' => 'SP',
                'cep' => '13010-000',
                'observacoes' => 'Cliente preferencial.',
                'custom' => [],
            ],
            'documento' => [
                'numero' => 'DOC-2026-001',
                'tipo' => 'Orçamento',
                'status' => 'aberto',
                'emissao' => $today,
                'validade' => now()->addDays(30)->format('d/m/Y'),
                'inicio' => $today,
                'fim' => now()->addMonths(3)->format('d/m/Y'),
                'observacoes' => 'Observações de exemplo para pré-visualização.',
                'deposito' => 'Depósito central',
                'canal' => 'Balcão',
                'processo_publico' => '',
                'contrato_publico' => '',
                'empenho' => '',
                'pedido_compra' => 'PC-100',
                'custom' => [],
            ],
            'totais' => [
                'subtotal' => 'R$ 1.500,00',
                'desconto' => 'R$ 50,00',
                'frete' => 'R$ 100,00',
                'impostos' => 'R$ 120,00',
                'bruto' => 'R$ 1.550,00',
                'retencao' => 'R$ 0,00',
                'liquido' => 'R$ 1.550,00',
                'valor' => 'R$ 1.550,00',
                'pago' => 'R$ 0,00',
                'saldo' => 'R$ 1.550,00',
                'total' => 'R$ 1.550,00',
            ],
            'data' => [
                'hoje' => $today,
                'agora' => now()->format('d/m/Y H:i'),
                'extenso' => now()->locale('pt_BR')->translatedFormat('j \d\e F \d\e Y'),
                'mes' => now()->locale('pt_BR')->translatedFormat('F'),
                'ano' => now()->format('Y'),
            ],
            'pagina' => '1',
            'paginas' => '1',
            'items' => [
                ['codigo' => 'LOC-01', 'descricao' => 'Serviço de locação', 'unidade' => 'UN', 'quantidade' => 2, 'valor_unitario' => 500, 'desconto' => 0, 'total' => 1000],
                ['codigo' => 'TX-01', 'descricao' => 'Taxa de instalação', 'unidade' => 'UN', 'quantidade' => 1, 'valor_unitario' => 500, 'desconto' => 50, 'total' => 450],
            ],
            'settlements' => [
                ['data' => $today, 'valor' => 'R$ 750,00', 'forma' => 'PIX', 'conta' => 'Conta Corrente', 'observacoes' => ''],
            ],
            'fiscal_items' => [
                ['descricao' => 'Serviço prestado', 'quantidade' => 1, 'valor_unitario' => 1550, 'total' => 1550, 'ncm' => '00000000', 'cfop' => '5933', 'unidade' => 'UN'],
            ],
            'titles' => [
                ['descricao' => 'Parcela 1/3', 'numero' => 'A1B2C3D4', 'vencimento' => now()->addDays(30)->format('d/m/Y'), 'valor' => 'R$ 516,67', 'saldo' => 'R$ 516,67', 'status' => 'Em aberto', 'parcela' => '1/3'],
            ],
        ];

        $title = [
            'descricao' => 'Fatura de locação — Março/2026',
            'numero' => 'A1B2C3D4',
            'uuid' => 'a1b2c3d4-0000-0000-0000-000000000001',
            'tipo' => 'Conta a receber',
            'status' => 'Em aberto',
            'valor' => 'R$ 1.550,00',
            'bruto' => 'R$ 1.550,00',
            'retencao' => 'R$ 0,00',
            'juros' => 'R$ 0,00',
            'desconto' => 'R$ 0,00',
            'vencimento' => now()->addDays(10)->format('d/m/Y'),
            'emissao' => $today,
            'competencia' => $today,
            'parcela' => '1',
            'parcelas' => '1',
            'parcela_label' => '1/1',
            'pago' => 'R$ 0,00',
            'saldo' => 'R$ 1.550,00',
            'centro_custo' => 'Locação',
            'conta_contabil' => 'Receitas de locação',
            'forma_pagamento' => 'Boleto',
            'observacoes' => '',
            'custom' => [],
        ];

        return match ($type) {
            PrintDocumentType::Invoice => array_merge($base, [
                'titulo' => $title,
            ]),
            PrintDocumentType::Receipt => array_merge($base, [
                'titulo' => [...$title, 'status' => 'Parcial', 'pago' => 'R$ 750,00', 'saldo' => 'R$ 800,00'],
                'recibo' => [
                    'total_recebido' => 'R$ 750,00',
                    'saldo_aberto' => 'R$ 800,00',
                    'data' => $today,
                ],
            ]),
            PrintDocumentType::Fiscal => array_merge($base, [
                'fiscal' => [
                    'tipo' => 'NFS-e',
                    'status' => 'autorizado',
                    'numero' => 'NFSE-001',
                    'serie' => '1',
                    'modelo' => 'SE',
                    'chave' => '35260101234567890123456789012345678901234567890',
                    'protocolo' => 'PROT-123',
                    'emissao' => $today,
                    'competencia' => $today,
                    'vencimento' => now()->addDays(10)->format('d/m/Y'),
                    'autorizado_em' => now()->format('d/m/Y H:i'),
                ],
            ]),
            PrintDocumentType::Boleto, PrintDocumentType::Carne => array_merge($base, [
                'titulo' => $title,
                'boleto' => ['nosso_numero' => '123456789012', 'linha' => '34191.79001 01043.510047 91020.150008 1 84410000015500', 'quantidade' => '1'],
            ]),
            PrintDocumentType::Contract => array_merge($base, [
                'vendedor' => [
                    'nome' => 'João Vendedor',
                    'documento' => '123.456.789-00',
                    'email' => 'joao@gestaohub.test',
                    'telefone' => '(11) 98888-0000',
                ],
                'contrato' => [
                    'clausulas' => "CLÁUSULA 1 — Do objeto\n\nO presente contrato tem por objeto a locação de equipamentos.\n\nCLÁUSULA 2 — Do prazo\n\nVigência de 90 dias.",
                    'inicio' => $today,
                    'fim' => now()->addMonths(3)->format('d/m/Y'),
                ],
            ]),
            PrintDocumentType::PdvReceipt => array_merge($base, [
                'documento' => [...$base['documento'], 'tipo' => 'Recibo de venda'],
                'pdv' => [
                    'caixa' => 'Caixa 01',
                    'operador' => 'Maria Operadora',
                    'rodape' => 'Obrigado pela preferência!',
                    'nao_fiscal' => 'Não documento fiscal',
                ],
                'pagamentos' => [
                    ['forma' => 'Dinheiro', 'valor' => 'R$ 1.550,00'],
                ],
            ]),
            PrintDocumentType::Shipment => array_merge($base, [
                'documento' => [
                    ...$base['documento'],
                    'tipo' => 'Romaneio de envio',
                    'deposito' => 'Depósito central',
                    'previsto' => $today,
                ],
                'locacao' => [
                    'numero' => 'LOC-2026-001',
                    'inicio' => $today,
                    'fim' => now()->addDays(7)->format('d/m/Y'),
                ],
                'transportadora' => [
                    'nome' => 'Transportadora Exemplo',
                    'documento' => '11.222.333/0001-44',
                ],
                'items' => [
                    ['codigo' => 'AND-01', 'descricao' => 'Andaime modular', 'unidade' => 'UN', 'quantidade' => 4, 'serie' => ''],
                    ['codigo' => 'GER-01', 'descricao' => 'Gerador 5 kVA · SN-1001', 'unidade' => 'UN', 'quantidade' => 1, 'serie' => 'SN-1001'],
                ],
            ]),
            default => array_merge($base, [
                'vendedor' => [
                    'nome' => 'João Vendedor',
                    'documento' => '123.456.789-00',
                    'email' => 'joao@gestaohub.test',
                    'telefone' => '(11) 98888-0000',
                ],
            ]),
        };
    }
}
