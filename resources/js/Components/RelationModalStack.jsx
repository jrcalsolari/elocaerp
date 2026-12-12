import EntityRelationModalRenderer from '@/Components/EntityRelationModalRenderer';
import { relationModalZIndex } from '@/utils/relationModalZIndex';
import { createPortal } from 'react-dom';

function RelationModalEntry({ entry, onClose, onSuccess, zIndex }) {
    const handleSuccess = (record) => {
        onSuccess(entry, record);
    };

    return (
        <EntityRelationModalRenderer
            relationKey={entry.relationKey}
            modalType={entry.modalType}
            payload={entry.payload}
            onClose={onClose}
            onSuccess={handleSuccess}
            zIndex={zIndex}
        />
    );
}

export default function RelationModalStack({ stack, onClose, onSuccess }) {
    if (stack.length === 0) {
        return null;
    }

    const entry = stack[stack.length - 1];
    const zIndex = relationModalZIndex(stack.length);

    const content = (
        <RelationModalEntry
            entry={entry}
            onClose={onClose}
            onSuccess={onSuccess}
            zIndex={zIndex}
        />
    );

    if (typeof document !== 'undefined') {
        return createPortal(content, document.body);
    }

    return content;
}
