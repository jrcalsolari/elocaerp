import CockpitMetricCard from '@/Components/Cockpit/CockpitMetricCard';

export default function CockpitMetricGrid({ widgets = [], onWidgetClick }) {
    if (!widgets.length) {
        return (
            <p className="text-sm text-gray-500 dark:text-gray-400">
                Nenhum indicador disponível para esta aba.
            </p>
        );
    }

    return (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
            {widgets.map((widget) => (
                <CockpitMetricCard
                    key={widget.key}
                    widget={widget}
                    onClick={onWidgetClick}
                />
            ))}
        </div>
    );
}
