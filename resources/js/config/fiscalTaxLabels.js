/** Rótulos dos totais ICMSTot (NF-e) — espelha FiscalXmlTaxExtractor::extractIcmsTot */
export const ICMSTOT_LABELS = {
    vBC: 'Base ICMS',
    vICMS: 'Valor ICMS',
    vICMSDeson: 'ICMS desonerado',
    vFCPUFDest: 'FCP UF destino',
    vICMSUFDest: 'ICMS UF destino',
    vICMSUFRemet: 'ICMS UF remetente',
    vFCP: 'FCP',
    vBCST: 'Base ICMS ST',
    vST: 'Valor ICMS ST',
    vFCPST: 'FCP ST',
    vFCPSTRet: 'FCP ST retido',
    vProd: 'Total produtos',
    vFrete: 'Frete',
    vSeg: 'Seguro',
    vDesc: 'Desconto',
    vII: 'II',
    vIPI: 'Valor IPI',
    vIPIDevol: 'IPI devolvido',
    vPIS: 'Valor PIS',
    vCOFINS: 'Valor COFINS',
    vOutro: 'Outras despesas',
    vNF: 'Total da nota',
    vTotTrib: 'Total aprox. tributos',
    vICMSMono: 'ICMS monofásico',
    vICMSMonoRet: 'ICMS monof. retido',
    vICMSMonoReten: 'ICMS monof. retido ant.',
    qBCMono: 'Qtd base monofásico',
    vICMSMonoOp: 'ICMS monof. operação',
    vICMSMonoDif: 'ICMS monof. diferido',
};

/** Ordem de exibição agrupada (GestãoClick-like) */
export const ICMSTOT_DISPLAY_GROUPS = [
    {
        title: 'Valores da nota',
        fields: ['vProd', 'vFrete', 'vSeg', 'vDesc', 'vOutro', 'vNF'],
    },
    {
        title: 'ICMS',
        fields: [
            'vBC', 'vICMS', 'vBCST', 'vST', 'vICMSDeson',
            'vFCP', 'vFCPST', 'vFCPSTRet',
            'vFCPUFDest', 'vICMSUFDest', 'vICMSUFRemet',
            'vICMSMono', 'vICMSMonoRet', 'vICMSMonoReten', 'qBCMono', 'vICMSMonoOp', 'vICMSMonoDif',
        ],
    },
    {
        title: 'IPI · PIS · COFINS · II',
        fields: ['vIPI', 'vIPIDevol', 'vPIS', 'vCOFINS', 'vII', 'vTotTrib'],
    },
];

/** Destaques no resumo lateral / cards */
export const ICMSTOT_HIGHLIGHT_FIELDS = ['vProd', 'vST', 'vIPI', 'vPIS', 'vCOFINS', 'vNF'];

export const TAX_CODE_LABELS = {
    ICMS: 'ICMS',
    ST: 'ICMS ST',
    FCP: 'FCP',
    FCP_ST: 'FCP ST',
    ICMS_DESON: 'ICMS desonerado',
    ICMS_DIF: 'ICMS diferido',
    DIFAL: 'DIFAL',
    IPI: 'IPI',
    II: 'II',
    ISS: 'ISS',
    PIS: 'PIS',
    COFINS: 'COFINS',
    PISST: 'PIS ST',
    COFINSST: 'COFINS ST',
    IS: 'IS (reforma)',
    CBS: 'CBS',
    IBS_STATE: 'IBS UF',
    IBS_MUNICIPAL: 'IBS Mun.',
};

/** Ordem preferencial por item */
export const TAX_CODE_ORDER = [
    'ICMS', 'ST', 'FCP', 'FCP_ST', 'ICMS_DESON', 'ICMS_DIF', 'DIFAL',
    'IPI', 'II', 'ISS', 'PIS', 'COFINS', 'PISST', 'COFINSST', 'IS', 'CBS', 'IBS_STATE', 'IBS_MUNICIPAL',
];

export const GROUP_FIELD_LABELS = {
    variant: 'Modalidade',
    cst: 'CST',
    orig: 'Origem',
    mod_bc: 'Mod. BC',
    mod_bcst: 'Mod. BC ST',
    p_mvast: 'MVA ST',
    mot_des_icms: 'Mot. deson.',
    c_enq: 'Enq. IPI',
    class_trib: 'Class. trib.',
    v_icms_uf_remet: 'ICMS UF remet.',
    p_icms_inter: 'Alíq. interest.',
    p_icms_inter_part: 'Partilha ICMS',
};

export function icmsTotLabel(key) {
    return ICMSTOT_LABELS[key] ?? key;
}

export function taxCodeLabel(code) {
    return TAX_CODE_LABELS[code] ?? code;
}

export function formatTaxRate(value) {
    if (value == null || value === '') {
        return '—';
    }

    const num = Number(value);

    return Number.isFinite(num) ? `${num.toFixed(2).replace('.', ',')}%` : '—';
}

export function formatTaxGroups(groups = {}) {
    if (!groups || typeof groups !== 'object') {
        return [];
    }

    return Object.entries(groups)
        .filter(([, value]) => value != null && value !== '')
        .map(([key, value]) => ({
            key,
            label: GROUP_FIELD_LABELS[key] ?? key,
            value: typeof value === 'number'
                ? (key.startsWith('p_') || key.includes('rate') || key.includes('aliq')
                    ? formatTaxRate(value)
                    : value)
                : String(value),
        }));
}

export function sortTaxes(taxes = []) {
    return [...taxes].sort((a, b) => {
        const ai = TAX_CODE_ORDER.indexOf(a.tax_code);
        const bi = TAX_CODE_ORDER.indexOf(b.tax_code);

        return (ai === -1 ? 999 : ai) - (bi === -1 ? 999 : bi);
    });
}

export function isTaxRowEmpty(tax) {
    return Number(tax.amount) === 0
        && Number(tax.base_amount) === 0
        && Number(tax.rate) === 0;
}

export function buildIcmsTotEntries(taxSummary = {}, { showZeroValues = false } = {}) {
    const entries = [];

    ICMSTOT_DISPLAY_GROUPS.forEach((group) => {
        const rows = group.fields
            .filter((key) => taxSummary[key] != null)
            .map((key) => ({
                key,
                label: icmsTotLabel(key),
                value: taxSummary[key],
                highlight: key === 'vNF',
            }))
            .filter((row) => showZeroValues || Number(row.value) !== 0);

        if (rows.length > 0) {
            entries.push({ title: group.title, rows });
        }
    });

    return entries;
}

export function buildHighlightTaxLines(taxSummary = {}) {
    return ICMSTOT_HIGHLIGHT_FIELDS
        .filter((key) => taxSummary[key] != null && Number(taxSummary[key]) !== 0)
        .map((key) => ({
            key,
            label: icmsTotLabel(key),
            value: taxSummary[key],
            highlight: key === 'vNF',
        }));
}
