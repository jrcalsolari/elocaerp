import Icon from '@/Components/Icon';
import { ICONS } from '@/config/icons';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

function ActionsDropdown({ items, triggerRef, onClose }) {
    const menuRef = useRef(null);
    const [coords, setCoords] = useState({ top: 0, right: 0 });

    useLayoutEffect(() => {
        const update = () => {
            const trigger = triggerRef.current;

            if (!trigger) {
                return;
            }

            const rect = trigger.getBoundingClientRect();
            setCoords({
                top: rect.bottom + 4,
                right: Math.max(8, window.innerWidth - rect.right),
            });
        };

        update();
        window.addEventListener('resize', update);
        window.addEventListener('scroll', update, true);

        return () => {
            window.removeEventListener('resize', update);
            window.removeEventListener('scroll', update, true);
        };
    }, [triggerRef]);

    useEffect(() => {
        const onPointerDown = (event) => {
            if (menuRef.current?.contains(event.target) || triggerRef.current?.contains(event.target)) {
                return;
            }

            onClose();
        };

        document.addEventListener('mousedown', onPointerDown);

        return () => document.removeEventListener('mousedown', onPointerDown);
    }, [onClose, triggerRef]);

    return createPortal(
        <div
            ref={menuRef}
            role="menu"
            style={{ top: coords.top, right: coords.right }}
            className="fixed z-[100] max-h-80 min-w-[12rem] overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-900"
        >
            {items.map((item) => (
                <button
                    key={item.key}
                    type="button"
                    role="menuitem"
                    className={`flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-gray-100 dark:hover:bg-gray-800 ${
                        item.tone === 'danger'
                            ? 'text-red-700 dark:text-red-300'
                            : 'text-gray-700 dark:text-gray-200'
                    }`}
                    onClick={() => {
                        onClose();
                        item.onClick?.();
                    }}
                >
                    <Icon name={item.icon ?? ICONS.more} className="w-4 shrink-0 text-gray-400" />
                    {item.label}
                </button>
            ))}
        </div>,
        document.body,
    );
}

export default function TableRowActionsMenu({ items = [], triggerClassName = '' }) {
    const [open, setOpen] = useState(false);
    const triggerRef = useRef(null);

    if (!items.length) {
        return null;
    }

    return (
        <>
            <button
                ref={triggerRef}
                type="button"
                title="Mais ações"
                aria-label="Mais ações"
                aria-expanded={open}
                onClick={() => setOpen((value) => !value)}
                className={`inline-flex items-center justify-center rounded p-1.5 text-gray-600 transition-colors hover:text-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-1 dark:text-gray-400 dark:hover:text-indigo-400 ${triggerClassName}`}
            >
                <Icon name={ICONS.more} />
            </button>
            {open && (
                <ActionsDropdown
                    items={items}
                    triggerRef={triggerRef}
                    onClose={() => setOpen(false)}
                />
            )}
        </>
    );
}
