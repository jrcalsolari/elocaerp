import { digitsOnly } from '@/utils/formErrors';
import { useCallback, useState } from 'react';

export function usePartnerDocumentLookup() {
    const [loading, setLoading] = useState(false);
    const [lookupError, setLookupError] = useState(null);

    const lookup = useCallback(async (document) => {
        const clean = digitsOnly(document);
        if (clean.length !== 11 && clean.length !== 14) {
            return null;
        }

        setLoading(true);
        setLookupError(null);

        try {
            const response = await fetch(route('api.lookup.partners.by-document', clean), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            if (response.status === 404) {
                return null;
            }

            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                setLookupError(data.message ?? 'Não foi possível consultar o cadastro.');
                return null;
            }

            return await response.json();
        } catch {
            setLookupError('Consulta de parceiro indisponível.');
            return null;
        } finally {
            setLoading(false);
        }
    }, []);

    return { lookup, loading, lookupError };
}
