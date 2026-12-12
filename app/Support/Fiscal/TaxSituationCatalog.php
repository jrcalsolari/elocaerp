<?php

namespace App\Support\Fiscal;

/**
 * Tabelas oficiais de CST/CSOSN/origem (RFB, CONFAZ, ENCAT).
 *
 * Não existe API pública sem certificado para CST clássicos (ICMS, IPI, PIS, COFINS).
 * A BrasilAPI cobre NCM, não CST. A API Conformidade Fácil (IBS/CBS) exige
 * certificado ICP-Brasil — ver https://cff.svrs.rs.gov.br/api/v1/consultas/classTrib
 *
 * Fontes:
 * - ICMS CST: MOC NF-e, Tabela B (Ajuste SINIEF)
 * - CSOSN: Ajuste SINIEF 07/05, Anexo I
 * - Origem: MOC NF-e, Tabela A
 * - IPI: IN RFB nº 932/2009, Tabela I / EFD
 * - PIS/COFINS: EFD-Contribuições, Tabela 4.3.1
 * - IBS/CBS CST: NT 2025.001/002 RTC (ENCAT)
 * - Tipo de cálculo IPI/PIS/COFINS: MOC NF-e (alíquota % vs valor/quantidade por unidade)
 */
final class TaxSituationCatalog
{
    /**
     * Opções prontas para o formulário de grupo tributário.
     *
     * @return array<string, list<array{code: string, description: string, group?: string}>>
     */
    public static function forForm(): array
    {
        $pisCofins = self::map(self::pisCofins());

        return [
            'icms' => [
                ...self::map(self::icmsCst(), 'Regime normal (CST)'),
                ...self::map(self::icmsCsosn(), 'Simples Nacional (CSOSN)'),
            ],
            'ipi' => self::map(self::ipi()),
            'pis' => $pisCofins,
            'cofins' => $pisCofins,
            'ibs_cbs' => self::map(self::ibsCbs()),
            'origin' => self::map(self::origin()),
            'calculation_type' => self::map(self::calculationType()),
        ];
    }

    /**
     * @param  array<string, string>  $items
     * @return list<array{code: string, description: string, group?: string}>
     */
    private static function map(array $items, ?string $group = null): array
    {
        $mapped = [];

        foreach ($items as $code => $description) {
            $row = [
                'code' => (string) $code,
                'description' => $description,
            ];

            if ($group !== null) {
                $row['group'] = $group;
            }

            $mapped[] = $row;
        }

        return $mapped;
    }

    /** @return array<string, string> */
    private static function icmsCst(): array
    {
        return [
            '00' => 'Tributada integralmente',
            '10' => 'Tributada e com cobrança do ICMS por substituição tributária',
            '20' => 'Com redução de base de cálculo',
            '30' => 'Isenta ou não tributada e com cobrança do ICMS por ST',
            '40' => 'Isenta',
            '41' => 'Não tributada',
            '50' => 'Suspensão',
            '51' => 'Diferimento',
            '60' => 'ICMS cobrado anteriormente por substituição tributária',
            '70' => 'Com redução de BC e cobrança do ICMS por ST',
            '90' => 'Outras',
        ];
    }

    /** @return array<string, string> */
    private static function icmsCsosn(): array
    {
        return [
            '101' => 'Tributada pelo Simples Nacional com permissão de crédito',
            '102' => 'Tributada pelo Simples Nacional sem permissão de crédito',
            '103' => 'Isenção do ICMS no Simples Nacional para faixa de receita bruta',
            '201' => 'Tributada com permissão de crédito e com cobrança do ICMS por ST',
            '202' => 'Tributada sem permissão de crédito e com cobrança do ICMS por ST',
            '203' => 'Isenção do ICMS no SN para faixa de receita bruta e com cobrança do ICMS por ST',
            '300' => 'Imune',
            '400' => 'Não tributada pelo Simples Nacional',
            '500' => 'ICMS cobrado anteriormente por ST (substituído) ou por antecipação',
            '900' => 'Outros',
        ];
    }

    /**
     * Forma de apuração no XML da NF-e: percentual (pIPI/pPIS/pCOFINS)
     * ou valor/quantidade por unidade (vUnid / PISQtde / COFINSQtde).
     *
     * @return array<string, string>
     */
    private static function calculationType(): array
    {
        return [
            'percentual' => 'Alíquota percentual sobre a base de cálculo',
            'valor' => 'Valor fixo por unidade de produto',
            'quantidade' => 'Alíquota em reais por unidade de medida',
        ];
    }

    /** @return array<string, string> */
    private static function origin(): array
    {
        return [
            '0' => 'Nacional, exceto as indicadas nos códigos 3, 4, 5 e 8',
            '1' => 'Estrangeira — importação direta, exceto a indicada no código 6',
            '2' => 'Estrangeira — adquirida no mercado interno, exceto a indicada no código 7',
            '3' => 'Nacional, conteúdo de importação superior a 40% e inferior ou igual a 70%',
            '4' => 'Nacional, produzida conforme processos produtivos básicos',
            '5' => 'Nacional, conteúdo de importação inferior ou igual a 40%',
            '6' => 'Estrangeira — importação direta, sem similar nacional (lista CAMEX) e gás natural',
            '7' => 'Estrangeira — adquirida no mercado interno, sem similar nacional (lista CAMEX) e gás natural',
            '8' => 'Nacional, conteúdo de importação superior a 70%',
        ];
    }

    /** @return array<string, string> */
    private static function ipi(): array
    {
        return [
            '00' => 'Entrada com recuperação de crédito',
            '01' => 'Entrada tributada com alíquota zero',
            '02' => 'Entrada isenta',
            '03' => 'Entrada não-tributada',
            '04' => 'Entrada imune',
            '05' => 'Entrada com suspensão',
            '49' => 'Outras entradas',
            '50' => 'Saída tributada',
            '51' => 'Saída tributável com alíquota zero',
            '52' => 'Saída isenta',
            '53' => 'Saída não-tributada',
            '54' => 'Saída imune',
            '55' => 'Saída com suspensão',
            '99' => 'Outras saídas',
        ];
    }

    /** @return array<string, string> */
    private static function pisCofins(): array
    {
        return [
            '01' => 'Operação tributável com alíquota básica',
            '02' => 'Operação tributável com alíquota diferenciada',
            '03' => 'Operação tributável com alíquota por unidade de medida de produto',
            '04' => 'Operação tributável monofásica — revenda a alíquota zero',
            '05' => 'Operação tributável por substituição tributária',
            '06' => 'Operação tributável a alíquota zero',
            '07' => 'Operação isenta da contribuição',
            '08' => 'Operação sem incidência da contribuição',
            '09' => 'Operação com suspensão da contribuição',
            '49' => 'Outras operações de saída',
            '50' => 'Crédito — vinculada exclusivamente a receita tributada no mercado interno',
            '51' => 'Crédito — vinculada exclusivamente a receita não tributada no mercado interno',
            '52' => 'Crédito — vinculada exclusivamente a receita de exportação',
            '53' => 'Crédito — vinculada a receitas tributadas e não-tributadas no mercado interno',
            '54' => 'Crédito — vinculada a receitas tributadas no mercado interno e de exportação',
            '55' => 'Crédito — vinculada a receitas não-tributadas no mercado interno e de exportação',
            '56' => 'Crédito — vinculada a receitas tributadas e não-tributadas no mercado interno e de exportação',
            '60' => 'Crédito presumido — aquisição vinculada exclusivamente a receita tributada no mercado interno',
            '61' => 'Crédito presumido — aquisição vinculada exclusivamente a receita não-tributada no mercado interno',
            '62' => 'Crédito presumido — aquisição vinculada exclusivamente a receita de exportação',
            '63' => 'Crédito presumido — aquisição vinculada a receitas tributadas e não-tributadas no mercado interno',
            '64' => 'Crédito presumido — aquisição vinculada a receitas tributadas no mercado interno e de exportação',
            '65' => 'Crédito presumido — aquisição vinculada a receitas não-tributadas no mercado interno e de exportação',
            '66' => 'Crédito presumido — aquisição vinculada a receitas tributadas e não-tributadas no MI e exportação',
            '67' => 'Crédito presumido — outras operações',
            '70' => 'Aquisição sem direito a crédito',
            '71' => 'Aquisição com isenção',
            '72' => 'Aquisição com suspensão',
            '73' => 'Aquisição a alíquota zero',
            '74' => 'Aquisição sem incidência da contribuição',
            '75' => 'Aquisição por substituição tributária',
            '98' => 'Outras operações de entrada',
            '99' => 'Outras operações',
        ];
    }

    /** @return array<string, string> */
    private static function ibsCbs(): array
    {
        return [
            '000' => 'Tributação integral',
            '200' => 'Alíquota reduzida',
            '210' => 'Alíquota reduzida com redutor de BC',
            '220' => 'Alíquota fixa',
            '221' => 'Alíquota fixa proporcional',
            '222' => 'Redução de base de cálculo',
            '400' => 'Isenção',
            '410' => 'Imunidade e não incidência',
            '510' => 'Diferimento',
            '515' => 'Diferimento com redução',
            '550' => 'Suspensão',
            '620' => 'Monofásica',
            '800' => 'Transferência de crédito',
            '810' => 'Ajuste IBS na ZFM',
            '811' => 'Ajustes',
            '820' => 'Tributação em documento específico',
            '830' => 'Exclusão da base de cálculo',
        ];
    }
}
