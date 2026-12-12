import { useEffect, useState } from 'react';
import { requestApi } from '@/utils/apiV1Client';

/**
 * Widget para dados externos (RF-ELO-06) — credenciais ficam no backend.
 */
export default function ConstrutorExternalData({ connectionId, path, render }) {
    const [data, setData] = useState(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        let cancelled = false;

        requestApi({
            method: 'GET',
            path: `/api/v1/construtor/connections/${connectionId}/proxy`,
            query: { path },
        })
            .then((response) => {
                if (!cancelled) {
                    setData(response);
                }
            })
            .catch((fetchError) => {
                if (!cancelled) {
                    setError(fetchError.message ?? 'Erro ao carregar dados externos.');
                }
            });

        return () => {
            cancelled = true;
        };
    }, [connectionId, path]);

    if (error) {
        return <p className="text-sm text-red-600">{error}</p>;
    }

    if (data === null) {
        return <p className="text-sm text-gray-500">Carregando dados externos...</p>;
    }

    return render ? render(data) : <pre className="text-xs">{JSON.stringify(data, null, 2)}</pre>;
}
