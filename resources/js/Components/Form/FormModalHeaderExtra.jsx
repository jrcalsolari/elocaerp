import { useFormModal } from '@/Layouts/FormModalLayout';
import { useLayoutEffect } from 'react';

/** Injeta conteúdo à direita do título, no header fixo da modal. */
export default function FormModalHeaderExtra({ children }) {
    const modal = useFormModal();

    useLayoutEffect(() => {
        if (!modal?.setHeaderExtra) {
            return undefined;
        }

        modal.setHeaderExtra(children);

        return () => modal.setHeaderExtra(null);
    }, [modal, children]);

    if (modal?.setHeaderExtra) {
        return null;
    }

    return <div className="mb-4 flex justify-end">{children}</div>;
}
