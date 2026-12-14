import Icon from '@/Components/Icon';
import StatusBadge from '@/Components/StatusBadge';
import { CATEGORY_META } from '@/Pages/Settings/Statuses/Partials/StatusForm';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const CATEGORIES = ['todo', 'in_progress', 'done', 'cancelled'];

/** Quadro do módulo: uma coluna por categoria; arrastar reordena as situações. */
export default function StatusBoard({ workflow, onOpen, onSaved }) {
    const [items, setItems] = useState(workflow?.situations ?? []);
    const [dragging, setDragging] = useState(null);

    useEffect(() => setItems(workflow?.situations ?? []), [workflow]);

    if (!workflow) {
        return <p className="p-6 text-sm text-gray-500">Carregando quadro…</p>;
    }

    const persist = (ordered) => {
        router.post(
            route('settings.statuses.reorder'),
            { entity_type: workflow.entity_type, ids: ordered.map((item) => item.id) },
            { preserveScroll: true, preserveState: true, onSuccess: () => onSaved?.() },
        );
    };

    const dropOn = (target) => {
        if (!dragging || dragging === target.id) {
            return;
        }

        const moving = items.find((item) => item.id === dragging);

        if (!moving || moving.category !== target.category) {
            return;
        }

        const without = items.filter((item) => item.id !== dragging);
        const index = without.findIndex((item) => item.id === target.id);
        const next = [...without.slice(0, index), moving, ...without.slice(index)];

        setItems(next);
        persist(next);
    };

    return (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            {CATEGORIES.map((category) => {
                const column = items.filter((item) => item.category === category);
                const meta = CATEGORY_META[category];

                return (
                    <section key={category} className="rounded-xl bg-gray-50 p-3 dark:bg-gray-900/60">
                        <h3 className="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <Icon name={meta.icon} style={{ color: meta.color }} /> {meta.label}
                            <span className="ml-auto rounded-full bg-white px-2 text-gray-600 dark:bg-gray-800 dark:text-gray-300">{column.length}</span>
                        </h3>
                        <ul className="space-y-2">
                            {column.map((item) => (
                                <li
                                    key={item.id}
                                    draggable
                                    onDragStart={() => setDragging(item.id)}
                                    onDragEnd={() => setDragging(null)}
                                    onDragOver={(event) => event.preventDefault()}
                                    onDrop={() => dropOn(item)}
                                    className={`group flex cursor-grab items-center gap-2 rounded-lg border bg-white p-2.5 shadow-sm transition active:cursor-grabbing dark:bg-gray-900 ${
                                        dragging === item.id ? 'opacity-40' : 'border-gray-200 dark:border-gray-700'
                                    } ${item.is_active ? '' : 'opacity-60'}`}
                                    style={{ borderLeft: `4px solid ${item.color && item.color.startsWith('#') ? item.color : meta.color}` }}
                                >
                                    <Icon name="grip-vertical" className="text-gray-300" />
                                    <StatusBadge label={item.label} color={item.color} icon={item.icon} />
                                    {!item.is_active && <span className="text-[0.65rem] text-gray-400">inativa</span>}
                                    <button type="button" onClick={() => onOpen?.(item.id)} className="ml-auto text-xs text-gray-400 opacity-0 transition hover:text-indigo-600 group-hover:opacity-100" aria-label={`Editar ${item.label}`}>
                                        <Icon name="pen" />
                                    </button>
                                </li>
                            ))}
                            {column.length === 0 && <li className="rounded-lg border border-dashed border-gray-300 p-3 text-center text-xs text-gray-400 dark:border-gray-700">Nenhuma situação</li>}
                        </ul>
                    </section>
                );
            })}
        </div>
    );
}
