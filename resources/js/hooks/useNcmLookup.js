import { digitsOnly } from '@/utils/formErrors';
import { useCallback, useState } from 'react';

export function useNcmLookup() {
    const [loading, setLoading] = useState(false);
    const [lookupError, setLookupError] = useState(null);

    const lookup = useCallback(async (code) => {
        const clean = digitsOnly(code);

        if (clean.length !== 8) {
            return null;
        }

        setLoading(true);
        setLookupError(null);

        try {
            const response = await fetch(route('api.lookup.ncm', clean), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                setLookupError(data.message ?? 'NCM não encontrado na BrasilAPI — preencha manualmente.');
                return null;
            }

            return await response.json();
        } catch {
            setLookupError('Consulta de NCM indisponível — preencha manualmente.');
            return null;
        } finally {
            setLoading(false);
        }
    }, []);

    return { lookup, loading, lookupError };
}
