import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';

function MenuItem({ label, icon, disabled, danger, shortcut, onSelect }) {
    return (
        <button
            type="button"
            role="menuitem"
            disabled={disabled}
            onClick={() => {
                if (!disabled) {
                    onSelect();
                }
            }}
            className={`flex w-full items-center gap-2 px-3 py-2 text-left text-sm ${
                disabled
                    ? 'cursor-not-allowed text-gray-400 dark:text-gray-500'
                    : danger
                        ? 'text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40'
                        : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700'
            }`}
        >
            {icon && <i className={`fa-solid fa-${icon} w-4 text-center text-xs opacity-70`} aria-hidden />}
            <span className="flex-1">{label}</span>
            {shortcut && (
                <span className="text-[10px] uppercase tracking-wide text-gray-400">{shortcut}</span>
            )}
        </button>
    );
}

function MenuSeparator() {
    return <div className="my-1 border-t border-gray-200 dark:border-gray-600" role="separator" />;
}

export default function PrintBlockContextMenu({
    menu,
    canMoveUp = false,
    canMoveDown = false,
    onClose,
    onDuplicate,
    onDelete,
    onMoveUp,
    onMoveDown,
    onInsertTable,
    onInsertPageBreak,
}) {
    const menuRef = useRef(null);

    useEffect(() => {
        if (!menu) {
            return undefined;
        }

        const handlePointerDown = (event) => {
            if (menuRef.current?.contains(event.target)) {
                return;
            }
            onClose();
        };

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        const handleScroll = () => onClose();

        document.addEventListener('mousedown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);
        window.addEventListener('scroll', handleScroll, true);

        return () => {
            document.removeEventListener('mousedown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
            window.removeEventListener('scroll', handleScroll, true);
        };
    }, [menu, onClose]);

    useEffect(() => {
        if (!menu || !menuRef.current) {
            return;
        }

        const rect = menuRef.current.getBoundingClientRect();
        const padding = 8;
        let x = menu.x;
        let y = menu.y;

        if (x + rect.width > window.innerWidth - padding) {
            x = window.innerWidth - rect.width - padding;
        }
        if (y + rect.height > window.innerHeight - padding) {
            y = window.innerHeight - rect.height - padding;
        }

        menuRef.current.style.left = `${Math.max(padding, x)}px`;
        menuRef.current.style.top = `${Math.max(padding, y)}px`;
    }, [menu]);

    if (!menu) {
        return null;
    }

    const run = (action) => {
        action?.();
        onClose();
    };

    return createPortal(
        <div
            ref={menuRef}
            role="menu"
            aria-label="Ações do bloco"
            style={{ left: menu.x, top: menu.y }}
            className="fixed z-[100] min-w-[13rem] overflow-hidden rounded-md border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-600 dark:bg-gray-800"
        >
            <MenuItem
                label="Duplicar"
                icon="copy"
                shortcut="Ctrl+D"
                onSelect={() => run(onDuplicate)}
            />
            <MenuItem
                label="Mover para cima"
                icon="arrow-up"
                shortcut="Alt+↑"
                disabled={!canMoveUp}
                onSelect={() => run(onMoveUp)}
            />
            <MenuItem
                label="Mover para baixo"
                icon="arrow-down"
                shortcut="Alt+↓"
                disabled={!canMoveDown}
                onSelect={() => run(onMoveDown)}
            />
            <MenuSeparator />
            <MenuItem
                label="Inserir tabela abaixo"
                icon="table"
                onSelect={() => run(onInsertTable)}
            />
            <MenuItem
                label="Inserir quebra de página"
                icon="file-dashed-line"
                onSelect={() => run(onInsertPageBreak)}
            />
            <MenuSeparator />
            <MenuItem
                label="Excluir"
                icon="trash"
                danger
                shortcut="Del"
                onSelect={() => run(onDelete)}
            />
        </div>,
        document.body,
    );
}
