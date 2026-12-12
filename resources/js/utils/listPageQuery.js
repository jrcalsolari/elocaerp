import { compactListQuery } from '@/utils/workspaceTabUrl';

/** Monta parâmetros de listagem para partial reload (fora da URL visível). */
export function buildListQuery(filters = {}, overrides = {}) {
    return compactListQuery({
        search: overrides.search ?? filters.search ?? '',
        tql: overrides.tql ?? filters.tql ?? '',
        sort: overrides.sort ?? filters.sort ?? null,
        direction: overrides.direction ?? filters.direction ?? null,
        page: overrides.page ?? filters.page ?? 1,
        per_page: overrides.per_page ?? filters.per_page ?? null,
    });
}
