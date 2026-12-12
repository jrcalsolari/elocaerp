import ListSummaryChips from '@/Components/ListSummaryChips';
import { reloadListData } from '@/hooks/useWorkspaceModal';

const cards = [
    { key: 'active', label: 'Ativos', tone: 'green' },
    { key: 'awaiting_allocation', label: 'Aguardando alocação', tone: 'amber' },
    { key: 'return_dependent', label: 'Dependentes de retorno', tone: 'sky' },
    { key: 'completed', label: 'Concluídos', tone: 'indigo' },
];

export default function CommitmentSummaryCards({
    summary = {},
    filters = {},
    listOnly = ['items', 'filters', 'summary'],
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
        const data = summary[card.key] ?? { count: 0 };

        return {
            key: card.key,
            label: card.label,
            tone: card.tone,
            count: data.count,
            active: activeCard === card.key,
            onClick: () => applyCard(card.key),
        };
    });

    return <ListSummaryChips items={items} />;
}
