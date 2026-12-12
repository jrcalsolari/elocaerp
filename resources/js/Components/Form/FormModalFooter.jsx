import { useFormModal } from '@/Layouts/FormModalLayout';
import { useLayoutEffect } from 'react';

/** Registra botões de ação no footer fixo da modal (header/content/actions). */
export default function FormModalFooter({ children }) {
    const modal = useFormModal();

    useLayoutEffect(() => {
        if (!modal) {
            return undefined;
        }

        modal.setFooter(children);

        return () => modal.setFooter(null);
    }, [modal, children]);

    return null;
}
