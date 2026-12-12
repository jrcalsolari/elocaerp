/**
 * Rótulo "Novo/Nova" conforme gênero gramatical do substantivo.
 * @param {string} labelSingular ex.: "Transportadora", "Cliente"
 * @param {'m'|'f'} gender
 */
export function newEntityLabel(labelSingular, gender = 'm') {
    const article = gender === 'f' ? 'Nova' : 'Novo';

    return `${article} ${labelSingular.toLowerCase()}`;
}

/** Mapa de entidades femininas usadas em CTAs de listagem e lookups aninhados. */
export const feminineEntityLabels = new Set([
    'transportadora',
    'origem',
    'classificação',
    'classificacao',
    'unidade',
    'conta',
    'conta financeira',
    'conta contábil',
    'conta contabil',
    'filial',
    'situação',
    'situacao',
    'forma',
    'forma de pagamento',
    'balança',
    'balanca',
    'etiqueta',
    'política',
    'politica',
    'política de sla',
    'politica de sla',
    'caixa pdv',
    'tabela',
    'tabela de preço',
    'tabela de preco',
    'categoria',
    'atividade',
    'atividade de serviço',
    'atividade de servico',
    'natureza',
    'natureza de operação',
    'natureza de operacao',
    'tributação',
    'tributacao',
    'devolução',
    'devolucao',
    'vistoria',
    'locação',
    'locacao',
    'cotação',
    'cotacao',
]);

function feminineHeadNoun(labelSingular) {
    const normalized = labelSingular.toLowerCase().trim();

    if (feminineEntityLabels.has(normalized)) {
        return true;
    }

    const head = normalized.split(/[\s/]+/)[0];

    return feminineEntityLabels.has(head);
}

export function resolveNewEntityLabel(labelSingular) {
    const gender = feminineHeadNoun(labelSingular) ? 'f' : 'm';

    return newEntityLabel(labelSingular, gender);
}

const irregularPlurals = {
    canal: 'canais',
};

function pluralizePortugueseWord(word) {
    const lower = word.toLowerCase();

    if (irregularPlurals[lower]) {
        return irregularPlurals[lower];
    }

    if (lower.endsWith('ão')) {
        return `${lower.slice(0, -2)}ões`;
    }

    if (lower.endsWith('m')) {
        return `${lower.slice(0, -1)}ns`;
    }

    if (lower.endsWith('l')) {
        return `${lower.slice(0, -1)}is`;
    }

    if (/[rsz]$/.test(lower)) {
        return `${lower}es`;
    }

    return `${lower}s`;
}

/** Pluraliza o rótulo singular (ex.: "tipo de contato" → "tipos de contato"). */
export function pluralizeEntityLabel(labelSingular) {
    const normalized = labelSingular.toLowerCase().trim();
    const deMatch = normalized.match(/^(.+?)(\s+de\s+.+)$/);

    if (deMatch) {
        return `${pluralizePortugueseWord(deMatch[1])}${deMatch[2]}`;
    }

    return pluralizePortugueseWord(normalized);
}

export function resolveEmptyEntityTitle(labelSingular) {
    const article = feminineHeadNoun(labelSingular) ? 'Nenhuma' : 'Nenhum';

    return `${article} ${labelSingular.toLowerCase()}`;
}

export function resolveEmptyEntityMessage(labelSingular) {
    return `Cadastre ${pluralizeEntityLabel(labelSingular)} conforme necessário.`;
}
