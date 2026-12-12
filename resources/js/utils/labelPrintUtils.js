const TOKEN_PATTERN = /\{\{[^}]+\}\}/g;

const DEFAULT_FIELD_SUGGESTIONS = {
    '{{titulo}}': 'produto.nome',
    '{{codigo}}': 'produto.gtin',
    '{{preco}}': 'produto.preco',
    '{{campo}}': 'produto.nome',
    '{{produto.descricao}}': 'produto.nome',
    '{{produto.codigo_barras}}': 'produto.gtin',
};

const ASSET_FIELD_SUGGESTIONS = {
    '{{titulo}}': 'produto.nome',
    '{{codigo}}': 'bem.patrimonio',
    '{{preco}}': 'produto.preco',
    '{{campo}}': 'bem.serial',
    '{{produto.descricao}}': 'produto.nome',
    '{{produto.codigo_barras}}': 'bem.patrimonio',
};

export function extractTokensFromDesign(design) {
    const tokens = new Set();

    for (const element of design?.elements ?? []) {
        for (const token of extractTokensFromString(element.content ?? '')) {
            tokens.add(token);
        }
    }

    return [...tokens];
}

export function extractTokensFromString(content) {
    if (!content) {
        return [];
    }

    return [...content.matchAll(TOKEN_PATTERN)].map((match) => match[0]);
}

export function suggestMappings(tokens, sourceType = 'product') {
    const suggestions = sourceType === 'asset' ? ASSET_FIELD_SUGGESTIONS : DEFAULT_FIELD_SUGGESTIONS;
    const mappings = {};

    tokens.forEach((token) => {
        mappings[token] = suggestions[token] ?? '';
    });

    return mappings;
}

export function buildLabelPrintUrl({
    productLabelId,
    printConfigId,
    sourceType,
    mappings,
    productIds = [],
    assetIds = [],
    quantities = {},
    skipCells = 0,
    format = null,
}) {
    const params = new URLSearchParams();

    if (printConfigId) {
        params.set('print_config_id', printConfigId);
    } else {
        params.set('product_label_id', productLabelId);
        params.set('source_type', sourceType);
        Object.entries(mappings ?? {}).forEach(([token, field]) => {
            if (field) {
                params.set(`mappings[${token}]`, field);
            }
        });
    }

    if (sourceType === 'asset') {
        params.set('asset_ids', assetIds.join(','));
        assetIds.forEach((id) => {
            params.set(`asset_qty_${id}`, String(quantities[id] ?? 1));
        });
    } else {
        params.set('product_ids', productIds.join(','));
        productIds.forEach((id) => {
            params.set(`qty_${id}`, String(quantities[id] ?? 1));
        });
    }

    params.set('skip_cells', String(skipCells));

    if (format === 'pdf') {
        params.set('format', 'pdf');
    }

    return params;
}
