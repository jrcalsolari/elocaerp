import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';

function MenuItem({ label, disabled, onSelect }) {
    return (
        <button
            type="button"
            disabled={disabled}
            onClick={() => {
                if (!disabled) {
                    onSelect();
                }
            }}
            className={`flex w-full items-center px-3 py-2 text-left text-sm ${
                disabled
                    ? 'cursor-not-allowed text-gray-400 dark:text-gray-500'
                    : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700'
            }`}
        >
            {label}
        </button>
    );
}

export default function WorkspaceTabContextMenu({
    menu,
    tabs,
    onClose,
    onCloseTab,
    onCloseOtherTabs,
    onCloseTabsToRight,
    onCloseTabsToLeft,
    onCloseAllTabs,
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

        document.addEventListener('mousedown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('mousedown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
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

    const tabIndex = tabs.findIndex((tab) => tab.tabKey === menu.tab.tabKey);
    const canClose = menu.tab.closable;
    const canCloseOthers = tabs.some((tab) => tab.closable && tab.tabKey !== menu.tab.tabKey);
    const canCloseRight = tabs.some((tab, index) => index > tabIndex && tab.closable);
    const canCloseLeft = tabs.some((tab, index) => index < tabIndex && tab.closable);
    const canCloseAll = tabs.some((tab) => tab.closable);

    const run = (action) => {
        action();
        onClose();
    };

    return createPortal(
        <div
            ref={menuRef}
            role="menu"
            style={{ left: menu.x, top: menu.y }}
            className="fixed z-[100] min-w-[12rem] overflow-hidden rounded-md border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-600 dark:bg-gray-800"
        >
            <MenuItem
                label="Fechar aba"
                disabled={!canClose}
                onSelect={() => run(() => onCloseTab(menu.tab.tabKey))}
            />
            <MenuItem
                label="Fechar outras abas"
                disabled={!canCloseOthers}
                onSelect={() => run(() => onCloseOtherTabs(menu.tab.tabKey))}
            />
            <MenuItem
                label="Fechar abas à direita"
                disabled={!canCloseRight}
                onSelect={() => run(() => onCloseTabsToRight(menu.tab.tabKey))}
            />
            <MenuItem
                label="Fechar abas à esquerda"
                disabled={!canCloseLeft}
                onSelect={() => run(() => onCloseTabsToLeft(menu.tab.tabKey))}
            />
            <div className="my-1 border-t border-gray-200 dark:border-gray-600" />
            <MenuItem
                label="Fechar todas as abas"
                disabled={!canCloseAll}
                onSelect={() => run(onCloseAllTabs)}
            />
        </div>,
        document.body,
    );
}
