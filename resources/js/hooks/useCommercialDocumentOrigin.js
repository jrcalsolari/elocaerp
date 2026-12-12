import axios from 'axios';
import { router } from '@inertiajs/react';
import { useCallback, useState } from 'react';

export function useCommercialDocumentOrigin() {
    const [state, setState] = useState(null);

    const close = useCallback(() => {
        setState(null);
    }, []);

    const open = useCallback(async (document) => {
        if (!document?.id) {
            return;
        }

        setState({ loading: true, title: 'Carregando documento...' });

        try {
            const { data } = await axios.get(route('commercial.documents.show-panel', document.id));

            if (data.mode === 'navigate' && data.url) {
                setState(null);
                router.visit(data.url);

                return;
            }

            setState({
                loading: false,
                panel: data.panel,
                title: data.title,
                props: data.props,
            });
        } catch (error) {
            setState({
                loading: false,
                error: error?.response?.data?.message ?? 'Não foi possível abrir o documento de origem.',
            });
        }
    }, []);

    return {
        originModal: state,
        openCommercialDocument: open,
        closeCommercialDocument: close,
    };
}
