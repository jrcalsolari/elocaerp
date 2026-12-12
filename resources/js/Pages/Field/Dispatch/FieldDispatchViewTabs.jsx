import Icon from '@/Components/Icon';
import { Link } from '@inertiajs/react';

const VIEWS = [
    { route: 'field.dispatch.calendar', label: 'Calendário', icon: 'calendar' },
    { route: 'field.dispatch.timeline', label: 'Linha do tempo', icon: 'bars-staggered' },
    { route: 'field.dispatch.map', label: 'Mapa', icon: 'map' },
];

export default function FieldDispatchViewTabs({ filters = {} }) {
    const currentRoute = typeof route === 'function' ? route().current() : null;
    const query = new URLSearchParams();
    if (filters.technician_id) {
        query.set('technician_id', filters.technician_id);
    }
    if (filters.calendar_month) {
        query.set('calendar_month', filters.calendar_month);
    }
    if (filters.date_from) {
        query.set('date_from', filters.date_from);
    }
    if (filters.date_to) {
        query.set('date_to', filters.date_to);
    }
    const suffix = query.toString() ? `?${query.toString()}` : '';

    return (
        <div className="flex flex-wrap gap-1 rounded-xl border border-gray-200/80 bg-white/80 p-0.5 dark:border-gray-700 dark:bg-gray-800/80">
            {VIEWS.map((view) => {
                const href = `${route(view.route)}${suffix}`;
                const active = currentRoute === view.route;

                return (
                    <Link
                        key={view.route}
                        href={href}
                        preserveScroll
                        className={[
                            'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition',
                            active
                                ? 'bg-indigo-600 text-white shadow-sm'
                                : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700',
                        ].join(' ')}
                    >
                        <Icon name={view.icon} className="text-xs" />
                        {view.label}
                    </Link>
                );
            })}
        </div>
    );
}
