import { digitsOnly } from '@/utils/formErrors';
import { useCallback, useState } from 'react';

export function useCepLookup() {
    const [loading, setLoading] = useState(false);
    const [lookupError, setLookupError] = useState(null);

    const lookup = useCallback(async (cep) => {
        const clean = digitsOnly(cep);
        if (clean.length !== 8) {
            return null;
        }

        setLoading(true);
        setLookupError(null);

        try {
            const response = await fetch(route('api.lookup.cep', clean), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                setLookupError(data.message ?? 'CEP não encontrado — preencha manualmente.');
                return null;
            }

            return await response.json();
        } catch {
            setLookupError('Consulta de CEP indisponível — preencha manualmente.');
            return null;
        } finally {
            setLoading(false);
        }
    }, []);

    return { lookup, loading, lookupError };
}
