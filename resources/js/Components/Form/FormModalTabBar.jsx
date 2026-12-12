import { useFormModal } from '@/Layouts/FormModalLayout';
import { useLayoutEffect } from 'react';

/** Registra a barra de abas logo abaixo do header fixo da modal. */
export default function FormModalTabBar({ children }) {
    const modal = useFormModal();

    useLayoutEffect(() => {
        if (!modal) {
            return undefined;
        }

        modal.setTabBar(children);

        return () => modal.setTabBar(null);
    }, [modal, children]);

    if (!modal) {
        return children;
    }

    return null;
}
