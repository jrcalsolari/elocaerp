import axios from 'axios';
import { LIST_DEFAULT_PER_PAGE } from '@/config/pagination';

let csrfInitialized = false;

function getCookie(name) {
    const match = document.cookie.match(new RegExp(`(^|;\\s*)${name}=([^;]*)`));

    return match ? decodeURIComponent(match[2]) : null;
}

export async function ensureApiCsrf() {
    if (csrfInitialized) {
        return;
    }

    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
    csrfInitialized = true;
}

function resolvePath(path, context) {
    return path.replace(/\{\{([^}]+)\}\}/g, (_, expression) => {
        const value = resolveExpression(expression.trim(), context);

        return value == null ? '' : String(value);
    });
}

function resolveExpression(expression, context) {
    return expression.split('.').reduce((acc, key) => (acc == null ? acc : acc[key]), context);
}

function resolveValue(value, context) {
    if (typeof value === 'string' && /^\{\{[^}]+\}\}$/.test(value.trim())) {
        const expression = value.trim().slice(2, -2).trim();

        return resolveExpression(expression, context);
    }

    if (Array.isArray(value)) {
        return value.map((item) => resolveValue(item, context));
    }

    if (value && typeof value === 'object') {
        return Object.fromEntries(
            Object.entries(value).map(([key, nested]) => [key, resolveValue(nested, context)]),
        );
    }

    return value;
}

export function filtersToQuery(filterValues = {}) {
    const query = {};

    Object.entries(filterValues).forEach(([key, value]) => {
        if (value == null || value === '') {
            return;
        }

        if (typeof value === 'object' && 'value' in value) {
            if (value.value !== '' && value.value != null) {
                query[key] = value.value;
            }

            return;
        }

        query[key] = value;
    });

    return query;
}

export async function requestApi({ method, path, query = {}, body = null, context = {} }) {
    await ensureApiCsrf();

    const resolvedPath = resolvePath(path, context);
    const resolvedQuery = resolveValue(query, context);
    const resolvedBody = body == null ? undefined : resolveValue(body, context);

    const xsrfToken = getCookie('XSRF-TOKEN');

    const response = await axios({
        method: method.toLowerCase(),
        url: resolvedPath,
        params: resolvedQuery,
        data: resolvedBody,
        withCredentials: true,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
        },
    });

    return response.data;
}

/**
 * Carrega todas as páginas de um endpoint paginado (per_page padrão 100).
 */
export async function loadAllPages({ path, query = {}, perPage = 100, maxPages = 50 }) {
    const rows = [];
    let page = 1;
    let lastPage = 1;

    do {
        const payload = await requestApi({
            method: 'GET',
            path,
            query: { ...query, page, per_page: perPage },
        });
        const normalized = normalizeListResponse(payload);
        rows.push(...(normalized.data ?? []));
        lastPage = normalized.meta?.last_page ?? page;
        page += 1;
    } while (page <= lastPage && page <= maxPages);

    /**
     * Devolve as linhas como array, com `data` e `meta` também disponíveis: telas geradas usam tanto
     * `(await loadAllPages()).data` quanto o retorno direto como lista, e as duas formas precisam funcionar.
     */
    return Object.defineProperties(rows, {
        data: { value: rows, enumerable: false },
        meta: { value: { total: rows.length, loaded_pages: page - 1 }, enumerable: false },
    });
}

/**
 * Registro único da API Laravel (JsonResource): { data: { id, … } }.
 */
export function unwrapApiRecord(payload) {
    if (payload?.data != null && typeof payload.data === 'object' && !Array.isArray(payload.data)) {
        return payload.data;
    }

    return payload ?? {};
}

export function normalizeListResponse(payload) {
    if (Array.isArray(payload?.data)) {
        return {
            data: payload.data,
            meta: payload.meta ?? {
                current_page: payload.current_page ?? 1,
                last_page: payload.last_page ?? 1,
                total: payload.total ?? payload.data.length,
            },
        };
    }

    if (Array.isArray(payload)) {
        return {
            data: payload,
            meta: { current_page: 1, last_page: 1, total: payload.length },
        };
    }

    return {
        data: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
    };
}

function buildPaginationLinks(meta) {
    const current = Number(meta.current_page ?? 1);
    const last = Number(meta.last_page ?? 1);

    if (last <= 1) {
        return [];
    }

    const links = [
        {
            url: current > 1 ? `?page=${current - 1}` : null,
            label: '&laquo; Anterior',
            active: false,
        },
    ];

    for (let page = 1; page <= last; page += 1) {
        links.push({
            url: `?page=${page}`,
            label: String(page),
            active: page === current,
        });
    }

    links.push({
        url: current < last ? `?page=${current + 1}` : null,
        label: 'Próximo &raquo;',
        active: false,
    });

    return links;
}

/**
 * Formato esperado pelo DataTable (links + meta da API Laravel).
 */
export function paginatorFromListResponse(payload) {
    const normalized = normalizeListResponse(payload);
    const meta = normalized.meta ?? {};
    const data = normalized.data ?? [];

    const links = Array.isArray(payload?.links) ? payload.links : buildPaginationLinks(meta);

    const perPage = Number(meta.per_page);
    const resolvedPerPage = Number.isFinite(perPage) && perPage > 0 ? perPage : LIST_DEFAULT_PER_PAGE;
    const currentPage = Number(meta.current_page ?? 1);
    const total = Number(meta.total ?? data.length ?? 0);
    const from = meta.from ?? (data.length > 0 ? (currentPage - 1) * resolvedPerPage + 1 : 0);
    const to = meta.to ?? (data.length > 0 ? from + data.length - 1 : 0);

    return {
        data,
        links,
        current_page: currentPage,
        last_page: Number(meta.last_page ?? 1),
        per_page: resolvedPerPage,
        total,
        from,
        to,
    };
}
