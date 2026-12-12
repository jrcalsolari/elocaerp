/**
 * Utilitários do de/para dos webhooks de entrada (espelham PayloadPathResolver/InboundValueTransformer do backend
 * só para a prévia ao vivo; a conversão que vale é sempre a do servidor).
 */

export function parsePath(path) {
    if (typeof path !== 'string') {
        return null;
    }

    let rest = path.trim();
    if (rest === '$') {
        return [];
    }

    if (rest.startsWith('$root')) {
        rest = `$${rest.slice(5)}`;
    }

    if (rest.startsWith('$.')) {
        rest = rest.slice(2);
    } else if (rest.startsWith('$[')) {
        rest = rest.slice(1);
    } else {
        return null;
    }

    const segments = [];
    let buffer = '';

    for (let i = 0; i < rest.length; i += 1) {
        const char = rest[i];

        if (char === '.') {
            if (buffer) {
                segments.push(buffer);
                buffer = '';
            }
            continue;
        }

        if (char === '[') {
            if (buffer) {
                segments.push(buffer);
                buffer = '';
            }

            const close = rest.indexOf(']', i);
            if (close === -1) {
                return null;
            }

            let inner = rest.slice(i + 1, close).trim();
            if ((inner.startsWith("'") && inner.endsWith("'")) || (inner.startsWith('"') && inner.endsWith('"'))) {
                inner = inner.slice(1, -1);
            } else if (inner !== '*' && !/^\d+$/.test(inner)) {
                return null;
            }

            segments.push(inner);
            i = close;
            continue;
        }

        buffer += char;
    }

    if (buffer) {
        segments.push(buffer);
    }

    return segments;
}

export function getAtPath(payload, path) {
    const segments = parsePath(path);
    if (!segments || payload == null) {
        return undefined;
    }

    let nodes = [payload];
    let wildcard = false;

    for (const segment of segments) {
        const next = [];

        for (const node of nodes) {
            if (node == null || typeof node !== 'object') {
                continue;
            }

            if (segment === '*') {
                wildcard = true;
                next.push(...(Array.isArray(node) ? node : Object.values(node)));
                continue;
            }

            if (Object.prototype.hasOwnProperty.call(node, segment)) {
                next.push(node[segment]);
            }
        }

        nodes = next;
    }

    return wildcard ? nodes.filter((value) => value != null) : nodes[0];
}

/**
 * Caminho JSON de um nó da árvore (keys = lista de chaves/índices a partir da raiz).
 */
export function buildPath(keys) {
    return keys.reduce((path, key) => {
        if (typeof key === 'number' || key === '*') {
            return `${path}[${key}]`;
        }

        return /^[A-Za-z_][A-Za-z0-9_]*$/.test(key) ? `${path}.${key}` : `${path}['${key}']`;
    }, '$');
}

/**
 * Torna um caminho absoluto relativo ao elemento de uma lista: $.items[*].sku → $.sku.
 */
export function relativeToList(path, listPath) {
    if (!path || !listPath) {
        return path;
    }

    const normalizedList = listPath.endsWith('[*]') ? listPath : `${listPath}[*]`;
    const indexedPrefix = normalizedList.replace(/\[\*\]$/, '');

    if (path.startsWith(normalizedList)) {
        return `$${path.slice(normalizedList.length)}` || '$';
    }

    const indexed = path.match(new RegExp(`^${escapeRegExp(indexedPrefix)}\\[\\d+\\]`));
    if (indexed) {
        return `$${path.slice(indexed[0].length)}` || '$';
    }

    return `$root${path.slice(1)}`;
}

function escapeRegExp(text) {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

export function valueType(value) {
    if (value === null || value === undefined) {
        return 'null';
    }

    if (Array.isArray(value)) {
        return 'array';
    }

    return typeof value;
}

export function previewValue(value) {
    if (value === undefined) {
        return '—';
    }

    if (value === null) {
        return 'vazio';
    }

    if (typeof value === 'string') {
        return value.length > 60 ? `"${value.slice(0, 57)}…"` : `"${value}"`;
    }

    if (typeof value === 'object') {
        const json = JSON.stringify(value);

        return json.length > 60 ? `${json.slice(0, 57)}…` : json;
    }

    return String(value);
}

function isBlank(value) {
    return value === null || value === undefined || (typeof value === 'string' && value.trim() === '');
}

function toNumber(value, decimal = 'auto') {
    if (typeof value === 'number') {
        return value;
    }

    let text = String(value).replace(/[^\d,.-]/g, '');
    let separator = decimal;

    if (separator === 'auto') {
        const lastComma = text.lastIndexOf(',');
        const lastDot = text.lastIndexOf('.');
        separator = lastComma > -1 && lastComma > lastDot ? ',' : '.';
    }

    text = separator === ',' ? text.replace(/\./g, '').replace(',', '.') : text.replace(/,/g, '');
    const number = Number(text);

    if (Number.isNaN(number)) {
        throw new Error(`"${value}" não é um número`);
    }

    return number;
}

function toDate(value, format = 'auto') {
    if (format === 'timestamp' || (format === 'auto' && /^\d+$/.test(String(value)))) {
        let seconds = Number(value);
        if (seconds > 9999999999) {
            seconds = Math.floor(seconds / 1000);
        }

        return new Date(seconds * 1000).toISOString().slice(0, 10);
    }

    const text = String(value).trim();
    const patterns = {
        'd/m/Y': /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/,
        'm/d/Y': /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/,
        'Y-m-d': /^(\d{4})-(\d{2})-(\d{2})$/,
    };

    if (format !== 'auto') {
        const match = text.match(patterns[format]);
        if (!match) {
            throw new Error(`"${text}" não está no formato ${format}`);
        }

        const [year, month, day] = format === 'd/m/Y'
            ? [match[3], match[2], match[1]]
            : format === 'm/d/Y'
                ? [match[3], match[1], match[2]]
                : [match[1], match[2], match[3]];

        return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    }

    const parsed = new Date(text);
    if (Number.isNaN(parsed.getTime())) {
        throw new Error(`"${text}" não é uma data`);
    }

    return parsed.toISOString().slice(0, 10);
}

function applyTemplate(template, scope, root) {
    return String(template ?? '').replace(/\{(\$[^}]*)\}/g, (_, path) => {
        const value = path.startsWith('$root') ? getAtPath(root, `$${path.slice(5)}`) : getAtPath(scope, path);

        return value == null || typeof value === 'object' ? '' : String(value);
    });
}

/**
 * Prévia do valor final de um campo do de/para.
 *
 * @returns {{ value: any, error: string|null, pending: string|null }}
 */
export function previewField(field, scope, root) {
    if (!field) {
        return { value: undefined, error: null, pending: null };
    }

    let value;
    const hasFixed = field.fixed !== undefined && field.fixed !== null && field.fixed !== '';

    if (!hasFixed && field.source?.startsWith('$actions.')) {
        const [, key] = field.source.split('.');

        return { value: undefined, error: null, pending: `registro da ação "${key}"` };
    }

    if (hasFixed) {
        value = field.fixed;
    } else if (field.source) {
        value = field.source.startsWith('$root') ? getAtPath(root, `$${field.source.slice(5)}`) : getAtPath(scope, field.source);
    }

    try {
        for (const step of field.transforms ?? []) {
            const fn = step.fn;

            if (fn === 'default') {
                value = isBlank(value) ? step.value : value;
                continue;
            }

            if (fn === 'template') {
                value = applyTemplate(step.template, scope, root);
                continue;
            }

            if (isBlank(value)) {
                continue;
            }

            switch (fn) {
                case 'trim':
                    value = typeof value === 'string' ? value.trim() : value;
                    break;
                case 'upper':
                    value = String(value).toUpperCase();
                    break;
                case 'lower':
                    value = String(value).toLowerCase();
                    break;
                case 'digits_only':
                    value = String(value).replace(/\D+/g, '');
                    break;
                case 'truncate':
                    value = String(value).slice(0, Number(step.length) || 255);
                    break;
                case 'replace':
                    value = String(value).split(step.search ?? '').join(step.replace ?? '');
                    break;
                case 'number':
                    value = toNumber(value, step.decimal || 'auto');
                    break;
                case 'cents_to_decimal':
                    value = Math.round(toNumber(value, '.')) / 100;
                    break;
                case 'date':
                    value = toDate(value, step.format || 'auto');
                    break;
                case 'boolean':
                    value = typeof value === 'boolean'
                        ? value
                        : ['1', 'true', 'yes', 'y', 'sim', 's', 'on', 'ativo', 'active'].includes(String(value).trim().toLowerCase());
                    break;
                case 'value_map': {
                    const pairs = Object.fromEntries((step.map ?? []).map((entry) => [String(entry.from), entry.to]));
                    const key = typeof value === 'boolean' ? String(value) : String(value);
                    if (Object.prototype.hasOwnProperty.call(pairs, key)) {
                        value = pairs[key];
                    } else if (step.fallback === 'null') {
                        value = null;
                    } else if (step.fallback === 'error') {
                        throw new Error(`"${key}" não está no de-para`);
                    }
                    break;
                }
                case 'lookup':
                    return { value, error: null, pending: `busca em ${step.table || '?'}.${step.column || '?'}` };
                case 'link_lookup':
                    return { value, error: null, pending: `ID externo de ${step.entity_key || '?'}` };
                default:
                    break;
            }
        }
    } catch (error) {
        return { value: undefined, error: error.message, pending: null };
    }

    return { value, error: null, pending: null };
}

/**
 * Sugestão automática: casa nomes de campos do payload com campos do destino (name ≈ nome, sku, email...).
 */
const SYNONYMS = {
    name: ['name', 'nome', 'full_name', 'fullname', 'razao_social', 'title', 'titulo'],
    trade_name: ['trade_name', 'fantasia', 'nome_fantasia'],
    document: ['document', 'documento', 'cpf', 'cnpj', 'cpf_cnpj', 'tax_id', 'taxid'],
    email: ['email', 'e_mail', 'mail'],
    phone: ['phone', 'telefone', 'fone', 'tel'],
    whatsapp: ['whatsapp', 'celular', 'mobile', 'cellphone'],
    sku: ['sku', 'codigo', 'code', 'reference', 'referencia'],
    gtin: ['gtin', 'ean', 'barcode', 'codigo_barras'],
    quantity: ['quantity', 'qty', 'quantidade', 'qtd'],
    unit_price: ['unit_price', 'price', 'preco', 'valor_unitario', 'unitprice'],
    sale_price: ['sale_price', 'price', 'preco', 'preco_venda'],
    cost_price: ['cost_price', 'cost', 'custo', 'preco_custo'],
    description: ['description', 'descricao', 'desc'],
    notes: ['notes', 'note', 'observacao', 'observacoes', 'obs', 'comments'],
    amount: ['amount', 'valor', 'total', 'value'],
    due_date: ['due_date', 'vencimento', 'due', 'duedate', 'data_vencimento'],
    issue_date: ['issue_date', 'created_at', 'date', 'data', 'emissao', 'data_emissao'],
    discount: ['discount', 'desconto'],
    zip_code: ['zip_code', 'zipcode', 'cep', 'postal_code', 'zip'],
    street: ['street', 'rua', 'logradouro', 'address', 'endereco'],
    number: ['number', 'numero'],
    neighborhood: ['neighborhood', 'bairro', 'district'],
    city: ['city', 'cidade', 'municipio'],
    state: ['state', 'uf', 'estado'],
    complement: ['complement', 'complemento'],
};

function normalizeKey(key) {
    return String(key)
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/([a-z])([A-Z])/g, '$1_$2')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_');
}

/**
 * Lista folhas (caminho, chave, valor) de um objeto, sem descer em arrays.
 */
export function collectLeaves(value, prefix = '$', depth = 0) {
    if (value == null || typeof value !== 'object' || Array.isArray(value) || depth > 4) {
        return [];
    }

    return Object.entries(value).flatMap(([key, child]) => {
        const path = buildPath([...(parsePath(prefix) ?? []), key]);

        if (child && typeof child === 'object' && !Array.isArray(child)) {
            return collectLeaves(child, path, depth + 1);
        }

        if (Array.isArray(child)) {
            return [];
        }

        return [{ path, key, value: child }];
    });
}

export function suggestSource(fieldName, leaves) {
    const candidates = SYNONYMS[fieldName] ?? [fieldName.replace(/_id$/, '')];
    const normalized = candidates.map(normalizeKey);

    return leaves.find((leaf) => normalized.includes(normalizeKey(leaf.key)))?.path ?? null;
}

/**
 * Listas de objetos do payload (candidatas a tabelas filhas).
 */
export function collectLists(value, prefix = '$', depth = 0) {
    if (value == null || typeof value !== 'object' || depth > 4) {
        return [];
    }

    if (Array.isArray(value)) {
        return [];
    }

    return Object.entries(value).flatMap(([key, child]) => {
        const path = buildPath([...(parsePath(prefix) ?? []), key]);

        if (Array.isArray(child)) {
            return child.some((item) => item && typeof item === 'object')
                ? [{ path: `${path}[*]`, key, count: child.length, sample: child.find((item) => item && typeof item === 'object') }]
                : [];
        }

        return collectLists(child, path, depth + 1);
    });
}

export const TYPE_BADGES = {
    string: { label: 'texto', className: 'bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300' },
    number: { label: 'número', className: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' },
    boolean: { label: 'sim/não', className: 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300' },
    object: { label: 'objeto', className: 'bg-violet-50 text-violet-700 dark:bg-violet-950/50 dark:text-violet-300' },
    array: { label: 'lista', className: 'bg-fuchsia-50 text-fuchsia-700 dark:bg-fuchsia-950/50 dark:text-fuchsia-300' },
    null: { label: 'vazio', className: 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' },
};

export const FIELD_TYPE_LABELS = {
    string: 'Texto',
    number: 'Número',
    integer: 'Inteiro',
    date: 'Data',
    boolean: 'Sim/Não',
    email: 'E-mail',
    enum: 'Lista de opções',
    reference: 'Vínculo',
    object: 'Objeto',
};

/** Origem que aponta para o registro gravado por uma ação anterior do mesmo evento. */
export function actionReference(key, property = 'id') {
    return `$actions.${key}.${property}`;
}

export function isActionReference(source) {
    return typeof source === 'string' && source.startsWith('$actions.');
}

/**
 * Espelho de InboundFilterEvaluator (PHP) para mostrar ao vivo se a amostra atende à condição.
 * Devolve null quando não há regras.
 */
export function evaluateCondition(condition, payload) {
    const rules = (condition?.rules ?? []).filter((rule) => rule.path);

    if (rules.length === 0 || !payload) {
        return null;
    }

    const results = rules.map((rule) => evaluateRule(rule, payload));

    return condition?.match === 'any' ? results.some(Boolean) : results.every(Boolean);
}

export function evaluateRule(rule, payload) {
    const actual = parsePath(rule.path) ? getAtPath(payload, rule.path) : undefined;
    const expected = String(rule.value ?? '');
    const text = typeof actual === 'boolean' ? String(actual) : actual == null ? '' : typeof actual === 'object' ? JSON.stringify(actual) : String(actual);
    const lower = text.toLowerCase();
    const expectedLower = expected.toLowerCase();
    const isEmpty = actual == null || actual === '' || (Array.isArray(actual) && actual.length === 0);
    const list = expected.split(',').map((item) => item.trim()).filter(Boolean);
    const compare = () => {
        if (actual !== '' && expected !== '' && !Number.isNaN(Number(actual)) && !Number.isNaN(Number(expected))) {
            return Math.sign(Number(actual) - Number(expected));
        }

        const left = Date.parse(text);
        const right = Date.parse(expected);

        return Number.isNaN(left) || Number.isNaN(right) ? null : Math.sign(left - right);
    };

    switch (rule.operator) {
        case 'not_equals': return text !== expected;
        case 'in': return list.includes(text);
        case 'not_in': return !list.includes(text);
        case 'contains': return lower.includes(expectedLower);
        case 'not_contains': return !lower.includes(expectedLower);
        case 'starts_with': return lower.startsWith(expectedLower);
        case 'ends_with': return lower.endsWith(expectedLower);
        case 'greater_than': return compare() === 1;
        case 'greater_or_equal': return [0, 1].includes(compare());
        case 'less_than': return compare() === -1;
        case 'less_or_equal': return [0, -1].includes(compare());
        case 'exists': return !isEmpty;
        case 'not_exists': return isEmpty;
        case 'is_true': return ['true', '1', 'yes', 'sim', 's'].includes(lower);
        case 'is_false': return isEmpty || ['false', '0', 'no', 'nao', 'não', 'n'].includes(lower);
        default: return text === expected;
    }
}

/** Destinos agrupados por grupo (Cadastros, Comercial, Financeiro…), na ordem do catálogo. */
export function groupTargets(targets) {
    const groups = new Map();
    (targets ?? []).forEach((target) => {
        const group = target.group ?? 'Outros';
        groups.set(group, [...(groups.get(group) ?? []), target]);
    });

    return [...groups.entries()];
}
