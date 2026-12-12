<?php

namespace App\Support\Fiscal;

/**
 * Constantes fiscais com fonte primária. Não espalhar %/códigos nos services.
 */
final class FiscalRates
{
    /** @see https://www.planalto.gov.br/ccivil_03/leis/2003/l10.833compilado.htm Lei 10.833/2003 art. 10 IX */
    public const PIS_CUMULATIVE = 0.65;

    /** @see https://www.planalto.gov.br/ccivil_03/leis/2003/l10.833compilado.htm Lei 10.833/2003 art. 10 IX */
    public const COFINS_CUMULATIVE = 3.0;

    /** @see https://www.planalto.gov.br/ccivil_03/leis/2002/l10637.htm Lei 10.637/2002 */
    public const PIS_NON_CUMULATIVE = 1.65;

    /** @see https://www.planalto.gov.br/ccivil_03/leis/2003/l10.833compilado.htm Lei 10.833/2003 art. 2º */
    public const COFINS_NON_CUMULATIVE = 7.6;

    /** IN SRF 459/2004 + Lei 10.833/2003 art. 30 */
    public const PCR_PIS = 0.65;

    public const PCR_COFINS = 3.0;

    public const PCR_CSLL = 1.0;

    public const PCR_TOTAL = 4.65;

    /** @see https://www.planalto.gov.br/ccivil_03/leis/l8212cons.htm Lei 8.212/1991 */
    public const INSS_LABOR_ASSIGNMENT = 11.0;

    /** @see https://www.gov.br/nfse/pt-br */
    public const CTRIB_NAC_RENTAL_MOVABLE = '99.04.01';

    public const CTRIB_NAC_RENTAL_REALTY = '99.03.01';

    public const CST_IBS_INTEGRAL = '000';

    public const CLASS_TRIB_INTEGRAL = '000001';

    public const CST_IBS_TRANSFER = '410';

    public const CLASS_TRIB_TRANSFER = '410002';

    public const CLASS_TRIB_NON_INCIDENCE = '410999';

    public const CLASS_TRIB_REGULAR = '000001';

    public const CLASS_TRIB_REALTY_70 = '200027';

    /** CONFAZ — tabela nacional CFOP */
    public const CFOP_SHIPMENT_INTERNAL = '5908';

    public const CFOP_SHIPMENT_INTERSTATE = '6908';

    public const CFOP_RETURN_INTERNAL = '1908';

    public const CFOP_RETURN_INTERSTATE = '2908';

    public const CFOP_DEMO_INTERNAL = '5912';

    public const CFOP_SALE_INTERNAL = '5102';

    public const CFOP_SALE_INTERSTATE = '6102';

    public const CFOP_TRANSFER_INTERNAL = '5152';

    public const ICMS_CST_NOT_TAXED = '41';

    public const ICMS_CSOSN_NOT_TAXED = '400';

    /** IN RFB 1.234/2012 Anexo I */
    public const IN1234_RENTAL_CODE = '6190';

    public const IN1234_RENTAL_KEY = 'rental_movables';

    public const IN1234_GOODS_KEY = 'goods_general';

    /** LC 123/2006 — fator R ≥ 28% migra Anexo V → III */
    public const SIMPLES_FACTOR_R_THRESHOLD = 28.0;

    public const ALIQ_DECIMALS = 4;

    public const MONEY_DECIMALS = 2;

    public const SEFAZ_TOLERANCE = 0.01;
}
