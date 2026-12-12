import { digitsOnly } from '@/utils/formErrors';
import { useCallback, useState } from 'react';

export function useCnpjLookup() {
    const [loading, setLoading] = useState(false);
    const [lookupError, setLookupError] = useState(null);

    const lookup = useCallback(async (cnpj) => {
        const clean = digitsOnly(cnpj);
        if (clean.length !== 14) {
            return null;
        }

        setLoading(true);
        setLookupError(null);

        try {
            const response = await fetch(route('api.lookup.cnpj', clean), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                setLookupError(data.message ?? 'CNPJ não encontrado — preencha manualmente.');
                return null;
            }

            return await response.json();
        } catch {
            setLookupError('Consulta de CNPJ indisponível — preencha manualmente.');
            return null;
        } finally {
            setLoading(false);
        }
    }, []);

    return { lookup, loading, lookupError };
}
