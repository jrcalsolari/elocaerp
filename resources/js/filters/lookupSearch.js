import axios from 'axios';

export async function lookupSearch(entity, query) {
    const { data } = await axios.get(route('api.lookup.search', entity), {
        params: { q: query },
    });

    return Array.isArray(data) ? data : [];
}

export function lookupEntityFor(fieldKey, schema) {
    return schema?.conditionFields?.find((field) => field.key === fieldKey)?.lookupEntity ?? null;
}
