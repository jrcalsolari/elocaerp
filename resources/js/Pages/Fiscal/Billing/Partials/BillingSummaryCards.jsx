import ListSummaryChips from '@/Components/ListSummaryChips';
import { reloadListData } from '@/hooks/useWorkspaceModal';

const cards = [
    { key: 'pending', label: 'Pendentes', tone: 'sky' },
    { key: 'generate_today', label: 'A gerar hoje', tone: 'amber' },
    { key: 'generate_month', label: 'A gerar no mês', tone: 'orange' },
    { key: 'due_month', label: 'A vencer', tone: 'indigo' },
    { key: 'invoiced', label: 'Faturados', tone: 'green' },
    { key: 'blocked', label: 'Bloqueados', tone: 'gray' },
];

export default function BillingSummaryCards({
    summary = {},
    filters = {},
    listOnly = ['cycles', 'items', 'filters', 'summary', 'calendar', 'calendarMonth'],
}) {
    const activeCard = filters.summary_card ?? null;

    const applyCard = (key) => {
        reloadListData(
            {
                ...filters,
                summary_card: activeCard === key ? null : key,
                page: 1,
            },
            listOnly,
        );
    };

    const items = cards.map((card) => {
        const data = summary[card.key] ?? { count: 0, total: 0 };

        return {
            key: card.key,
            label: card.label,
            tone: card.tone,
            money: true,
            value: data.total,
            count: data.count,
            active: activeCard === card.key,
            onClick: () => applyCard(card.key),
        };
    });

    return <ListSummaryChips items={items} />;
}
