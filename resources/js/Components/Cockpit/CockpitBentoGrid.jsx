import CockpitKpiCard from '@/Components/Cockpit/CockpitKpiCard';
import { resolveSectionGrid } from '@/config/cockpitTheme';

export default function CockpitBentoGrid({ widgets = [], section = null, onWidgetClick }) {
    if (!widgets.length) {
        return null;
    }

    const { className, fillCell } = resolveSectionGrid(widgets, section);

    return (
        <div className={className}>
            {widgets.map((widget) => (
                <CockpitKpiCard
                    key={widget.key}
                    widget={widget}
                    fillCell={fillCell}
                    onClick={onWidgetClick}
                />
            ))}
        </div>
    );
}
